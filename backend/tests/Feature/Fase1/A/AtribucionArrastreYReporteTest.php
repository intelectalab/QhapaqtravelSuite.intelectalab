<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    lockSeededBookings();
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    freezeBusinessToday();
});

function arrastreOrigen(string $table, string $code): ?array
{
    return json_decode((string) rowOf($table, $code)->attribution, true);
}

function arrastreCadena(string $lastCampaign): array
{
    actingAsSeed('U02');
    $lead = test()->postJson('/api/v1/crm/leads', [
        'name' => 'Valeria Gutiérrez Soto', 'email' => 'valeria.arrastre@flujo.pe', 'phone' => '987 654 321', 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'paquete', 'destination' => 'Cusco', 'travel_date' => '2026-09-30', 'pax' => 2,
        'attribution' => ['first' => ['utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'cusco-verano'], 'last' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => $lastCampaign]],
    ])->assertCreated()->json('data.code');
    withinTenant(tenantA(), fn () => DB::table('crm_leads')->where('code', $lead)->update(['created_at' => now()]));

    actingAsSeed('U03');
    test()->postJson("/api/v1/crm/leads/{$lead}/take")->assertOk();
    test()->postJson("/api/v1/crm/leads/{$lead}/qualify", ['budget' => 25, 'authority' => 18, 'need' => 25, 'timeline' => 18, 'amount' => 1800, 'currency' => 'USD', 'mark_qualified' => true], critical((int) rowOf('crm_leads', $lead)->lock_version))->assertOk();
    $converted = test()->postJson("/api/v1/crm/leads/{$lead}/convert", [
        'doc_type' => 'DNI', 'doc_number' => '70451299', 'city' => 'Lima', 'opportunity_title' => 'Cusco mágico para dos', 'amount' => 1800, 'currency' => 'USD', 'expected_close_date' => '2026-10-15',
    ], critical((int) rowOf('crm_leads', $lead)->lock_version))->assertOk()->json('data');

    $quote = test()->postJson('/api/v1/quotes', [
        'client_code' => $converted['client'], 'opportunity_code' => $converted['opportunity'], 'title' => 'Cusco mágico 5D/4N para dos', 'travel_from' => '2026-09-30', 'travel_to' => '2026-10-04', 'currency' => 'USD', 'pax_adt' => 2, 'tax_pct' => 18,
        'items' => [['product_code' => 'CUS-PKG-5D4N', 'date' => '2026-09-30', 'qty' => 1, 'pax' => 2, 'segment' => 'Adulto']],
    ], critical())->assertCreated()->json('data.code');
    $approved = approvedQuote($quote);
    test()->postJson("/api/v1/quotes/{$quote}/convert", [], critical((int) $approved->lock_version))->assertSuccessful();
    $reservation = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('quote_id', $approved->id)->value('code'));

    return ['lead' => $lead, 'opportunity' => $converted['opportunity'], 'quote' => $quote, 'reservation' => $reservation];
}

it('el origen del lead aparece en la oportunidad y en la reserva que nacen de él', function () {
    $flow = arrastreCadena('marca-andes');
    $lead = arrastreOrigen('crm_leads', $flow['lead']);

    expect($lead['first']['campaign'])->toBe('cusco-verano')
        ->and($lead['last']['campaign'])->toBe('marca-andes')
        ->and(arrastreOrigen('crm_opportunities', $flow['opportunity']))->toBe($lead)
        ->and($flow['reservation'])->not->toBe('')
        ->and(arrastreOrigen('booking_reservations', $flow['reservation']))->toBe($lead);

    actingAsSeed('U01');
    expect($this->getJson("/api/v1/crm/opportunities/{$flow['opportunity']}")->assertOk()->json('data.attribution.first.label'))->toBe('facebook / paid')
        ->and($this->getJson("/api/v1/reservations/{$flow['reservation']}")->assertOk()->json('data.attribution.last'))->toMatchArray(['source' => 'google', 'medium' => 'cpc', 'campaign' => 'marca-andes', 'label' => 'google / cpc']);
});

it('el reporte de campañas suma leads, conversión, ticket promedio e ingreso cerrado por campaña en los dos modelos', function () {
    $campaign = withinTenant(tenantA(), fn () => DB::table('mkt_campaigns')->orderBy('code')->first(['code', 'name']));
    $flow = arrastreCadena(Str::lower($campaign->code));
    $revenue = (float) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('code', $flow['reservation'])->selectRaw('round(total_amount * coalesce(nullif(fx_rate, 0), 1), 2) as pen')->value('pen'));

    actingAsSeed('U01');
    $data = $this->getJson('/api/v1/reports/campanas?period=all')->assertOk()->json('data');
    $rows = collect($data['table']['rows']);
    $last = $rows->firstWhere('campaign', $campaign->name);
    $first = $rows->firstWhere('campaign', 'cusco-verano');

    expect($data['key'])->toBe('campanas')
        ->and($data['title'])->toBe('Campañas')
        ->and(array_column($data['kpis'], 'key'))->toBe(['attributed', 'campaigns', 'conversion', 'ticket', 'revenue'])
        ->and(array_column($data['charts'], 'key'))->toBe(['models', 'conversion'])
        ->and($last)->toMatchArray(['origin' => 'google / cpc', 'leads' => 1, 'won' => 1, 'conversion' => 100, 'reservations' => 1, 'revenue_first' => 0])
        ->and((float) $last['revenue'])->toBe($revenue)
        ->and((float) $last['ticket'])->toBe($revenue)
        ->and($first)->toMatchArray(['leads' => 0, 'reservations' => 0])
        ->and((float) $first['revenue_first'])->toBe($revenue)
        ->and($data['charts'][0]['labels'])->toBe(['Último contacto', 'Primer contacto'])
        ->and(collect($data['charts'][0]['series'])->firstWhere('value2', $revenue))->not->toBeNull()
        ->and($rows->firstWhere('campaign', 'Sin origen registrado'))->not->toBeNull()
        ->and((float) $data['table']['totals']['revenue'])->toBe(round((float) $rows->sum('revenue'), 2));

    foreach ($data['table']['rows'] as $row) {
        foreach ($data['table']['columns'] as $column) {
            expect($row)->toHaveKey($column['key']);
        }
    }
});

it('ventas ve la pestaña de campañas con su cartera y operaciones recibe 403 con el permiso requerido', function () {
    actingAsSeed('U03');
    $data = $this->getJson('/api/v1/reports/campanas?period=all')->assertOk()->json('data');
    expect(array_column($data['tabs'], 'key'))->toBe(['comercial', 'campanas', 'cotizaciones'])
        ->and($data['scope'])->toBe('own');

    actingAsSeed('U05');
    $response = $this->getJson('/api/v1/reports/campanas');
    expect($response)->toBeApiError(403, 'REP-BR-01')
        ->and($response->json('required_permissions'))->toContain('crm.leads.view');
});

it('el reporte de campañas de una agencia no ve los leads ni las reservas de otra', function () {
    arrastreCadena('solo-agencia-a');

    actingAsTenantBAdmin();
    $rows = collect($this->getJson('/api/v1/reports/campanas?period=all')->assertOk()->json('data.table.rows'));

    expect($rows->pluck('campaign')->all())->not->toContain('solo-agencia-a');
});
