<?php

use App\Domain\Admin\Listeners\QueueWebhookDeliveries;
use App\Domain\Admin\Support\OperationalWebhooks;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Finance\Events\PaymentApplied;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/apoyo.php';

beforeEach(function () {
    lockSeededBookings();
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    freezeBusinessToday();
    w3PauseSeeded();
});

it('un lead registrado desde el panel, la API o el sitio dispara lead.created con su origen completo', function () {
    $hook = w3Hook(['lead.created']);

    actingAsSeed('U02');
    $panel = $this->postJson('/api/v1/crm/leads', w3Lead([
        'attribution' => ['first' => ['utm_source' => 'facebook', 'utm_medium' => 'paid', 'utm_campaign' => 'cusco-verano'], 'last' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'marca-andes', 'gclid' => 'Cj0-prueba']],
    ]))->assertCreated()->json('data.code');

    $key = w3Key(['crm:write']);
    $api = w3Call('POST', '/api/v1/crm/leads', $key['token'], w3Lead(['utm_source' => 'boletin', 'utm_medium' => 'email', 'utm_campaign' => 'dic-2026']))->assertCreated()->json('data.code');

    $site = $this->postJson('/api/v1/public/leads', [
        'name' => 'Rosa Huamán Flores', 'email' => 'rosa.webhook@viajera.pe', 'phone' => '+51 955 112 233', 'destinations' => ['cusco'], 'start_date' => now()->addMonths(2)->toDateString(), 'adults' => 2, 'consent' => true,
        'attribution' => ['last' => ['utm_source' => 'instagram', 'utm_medium' => 'social', 'utm_campaign' => 'reels-cusco']],
    ], siteOf(extra: critical()))->assertCreated()->json('data.code');

    $events = w3Outbox('lead.created')->keyBy('code');

    expect($events->keys()->all())->toBe([$panel, $api, $site])
        ->and($events[$panel]['origin'])->toMatchArray(['channel' => ['code' => 'web', 'label' => $events[$panel]['origin']['channel']['label']], 'utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'marca-andes', 'click_id_type' => 'gclid'])
        ->and($events[$panel]['origin']['first_touch']['campaign'])->toBe('cusco-verano')
        ->and($events[$panel]['origin']['source']['code'])->toBe('formulario_web')
        ->and($events[$api]['origin']['utm_campaign'])->toBe('dic-2026')
        ->and($events[$site]['origin']['utm_campaign'])->toBe('reels-cusco')
        ->and($events[$site]['origin']['channel']['code'])->toBe('web')
        ->and($events[$site]['email'])->toBe('rosa.webhook@viajera.pe');

    w3Relay();
    $deliveries = w3Deliveries($hook);

    expect($deliveries)->toHaveCount(3)
        ->and($deliveries->pluck('type')->unique()->all())->toBe(['lead.created'])
        ->and($deliveries->pluck('entity')->all())->toBe([$panel, $api, $site])
        ->and($deliveries[0]['payload'])->toHaveKeys(['id', 'type', 'api_version', 'created_at', 'tenant_id', 'data'])
        ->and($deliveries[0]['payload']['data']['origin']['utm_campaign'])->toBe('marca-andes')
        ->and($deliveries[0]['payload']['data'])->not->toHaveKey('correlation_id');
});

it('un lead marcado como duplicado no dispara lead.created y sin suscripción no se escribe ningún evento', function () {
    actingAsSeed('U02');
    $first = w3Lead(['email' => 'repetido.w3@prueba.pe']);
    $this->postJson('/api/v1/crm/leads', $first)->assertCreated();

    expect(w3Outbox('lead.created'))->toHaveCount(0);

    w3Hook(['lead.created']);
    $this->postJson('/api/v1/crm/leads', $first)->assertStatus(409);
    $duplicate = $this->postJson('/api/v1/crm/leads', [...$first, 'duplicate_resolution' => 'mark_duplicate'])->assertCreated()->json('data.code');

    expect(rowOf('crm_leads', $duplicate)->status)->toBe('duplicado')
        ->and(w3Outbox('lead.created'))->toHaveCount(0);
});

it('el embudo dispara lead asignado, calificado y convertido, el cambio de etapa, la cotización aprobada y la oportunidad ganada', function () {
    w3Hook(['lead.assigned', 'lead.qualified', 'lead.converted', 'opportunity.stage_changed', 'opportunity.won', 'quote.approved']);

    actingAsSeed('U02');
    $lead = $this->postJson('/api/v1/crm/leads', w3Lead(['travel_date' => now()->addMonths(2)->toDateString(), 'attribution' => ['last' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'embudo-w3']]]))->assertCreated()->json('data.code');

    actingAsSeed('U03');
    $this->postJson("/api/v1/crm/leads/{$lead}/take")->assertOk();
    $this->postJson("/api/v1/crm/leads/{$lead}/qualify", ['budget' => 25, 'authority' => 18, 'need' => 25, 'timeline' => 18, 'mark_qualified' => true], critical((int) rowOf('crm_leads', $lead)->lock_version))->assertOk();
    $converted = $this->postJson("/api/v1/crm/leads/{$lead}/convert", [
        'doc_type' => 'DNI', 'doc_number' => '70451288', 'city' => 'Lima', 'opportunity_title' => 'Cusco para dos', 'amount' => 1800, 'currency' => 'USD', 'expected_close_date' => now()->addMonth()->toDateString(),
    ], critical((int) rowOf('crm_leads', $lead)->lock_version))->assertOk()->json('data');

    $quote = $this->postJson('/api/v1/quotes', [
        'client_code' => $converted['client'], 'opportunity_code' => $converted['opportunity'], 'title' => 'Cusco 5D/4N para dos', 'travel_from' => now()->addMonths(2)->toDateString(), 'travel_to' => now()->addMonths(2)->addDays(4)->toDateString(), 'currency' => 'USD', 'pax_adt' => 2, 'tax_pct' => 18,
        'items' => [['product_code' => 'CUS-PKG-5D4N', 'date' => now()->addMonths(2)->toDateString(), 'qty' => 1, 'pax' => 2, 'segment' => 'Adulto']],
    ], critical())->assertCreated()->json('data.code');
    $approved = approvedQuote($quote);
    $this->postJson("/api/v1/quotes/{$quote}/convert", [], critical((int) $approved->lock_version))->assertSuccessful();

    $assigned = w3Outbox('lead.assigned')->firstWhere('code', $lead);
    $qualified = w3Outbox('lead.qualified')->firstWhere('code', $lead);
    $leadConverted = w3Outbox('lead.converted')->firstWhere('code', $lead);
    $stages = w3Outbox('opportunity.stage_changed')->where('code', $converted['opportunity'])->values();
    $won = w3Outbox('opportunity.won')->firstWhere('code', $converted['opportunity']);

    expect($assigned['owner']['name'])->toBe(rowOf('iam_users', 'U03')->name)
        ->and($qualified['status'])->toBe('calificado')
        ->and($qualified['bant'])->toEqual(['budget' => 25, 'authority' => 18, 'need' => 25, 'timeline' => 18])
        ->and($leadConverted['converted'])->toMatchArray(['client' => $converted['client'], 'opportunity' => $converted['opportunity']])
        ->and($leadConverted['origin']['utm_campaign'])->toBe('embudo-w3')
        ->and($stages->map(fn (array $event): string => $event['previous_stage']['code'].'>'.$event['stage']['code'])->all())->toBe(['descubrimiento>cotizacion', 'cotizacion>ganada'])
        ->and($won['stage']['code'])->toBe('ganada')
        ->and($won['lead'])->toBe($lead)
        ->and($won['origin']['utm_campaign'])->toBe('embudo-w3');

    $this->postJson('/api/v1/quotes/COT-2026-00188/approve', ['approved_by_name' => 'Gabriela Ríos', 'channel' => 'Correo electrónico del cliente', 'ref' => 'Correo del cliente'], critical((int) rowOf('quote_quotes', 'COT-2026-00188')->lock_version))->assertOk();

    $quoteApproved = w3Outbox('quote.approved')->firstWhere('code', 'COT-2026-00188');

    expect($quoteApproved['status'])->toBe('aprobada')
        ->and($quoteApproved['approval']['by'])->toBe('Gabriela Ríos')
        ->and($quoteApproved['total'])->toMatch('/^\d+\.\d{2}$/')
        ->and($quoteApproved)->not->toHaveKey('cost_total');
});

it('descartar un lead y perder una oportunidad llevan el motivo codificado y el paso o la etapa', function () {
    $hook = w3Hook(['lead.discarded', 'opportunity.lost']);

    actingAsSeed('U02');
    $lead = $this->postJson('/api/v1/crm/leads', w3Lead())->assertCreated()->json('data.code');
    $this->postJson("/api/v1/crm/leads/{$lead}/discard", ['reason' => 'spam_o_prueba', 'detail' => 'Formulario de prueba'], critical((int) rowOf('crm_leads', $lead)->lock_version))->assertOk();

    actingAsSeed('U01');
    $this->postJson('/api/v1/crm/opportunities/OPP-0117/stage', ['stage' => 'perdida', 'lost_reason' => 'precio'], critical((int) rowOf('crm_opportunities', 'OPP-0117')->lock_version))->assertOk();

    $discarded = w3Outbox('lead.discarded')->firstWhere('code', $lead);
    $lost = w3Outbox('opportunity.lost')->firstWhere('code', 'OPP-0117');

    expect($discarded['discarded'])->toMatchArray(['detail' => 'Formulario de prueba', 'step' => 2, 'step_status' => 'nuevo'])
        ->and($discarded['discarded']['reason']['code'])->toBe('spam_o_prueba')
        ->and($discarded['status'])->toBe('descartado')
        ->and($lost['lost']['reason']['code'])->toBe('precio')
        ->and($lost['lost']['at_stage']['code'])->toBe('descubrimiento')
        ->and($lost['stage']['code'])->toBe('perdida')
        ->and($lost['previous_stage']['code'])->toBe('descubrimiento');

    w3Relay();

    expect(w3Deliveries($hook)->pluck('type')->sort()->values()->all())->toBe(['lead.discarded', 'opportunity.lost']);
});

it('los cuatro eventos de reserva y cobro siguen llegando igual, sin campos de costo', function () {
    $hook = w3Hook(['reservation.confirmed', 'reservation.cancelled', 'payment.applied', 'voucher.issued']);

    withinTenant(tenantA(), function (): void {
        foreach (['ReservationConfirmed' => 'RES-W3-1', 'ReservationCancelled' => 'RES-W3-2', 'PaymentConfirmed' => 'RES-W3-3', 'VoucherIssued' => 'RES-W3-4'] as $event => $code) {
            DB::table('sys_outbox')->insert(['tenant_id' => tenantA()->getKey(), 'aggregate_type' => 'booking_reservation', 'aggregate_id' => (string) Str::uuid7(), 'event' => $event, 'payload' => json_encode(['reservation_code' => $code, 'total' => '100.00', 'cost_total' => '60.00', 'margin_pct' => '40']), 'status' => 'pending', 'attempts' => 0, 'available_at' => now()]);
        }
    });
    w3Relay();
    $deliveries = w3Deliveries($hook);

    expect($deliveries->pluck('type')->all())->toBe(['reservation.confirmed', 'reservation.cancelled', 'payment.applied', 'voucher.issued'])
        ->and($deliveries->pluck('entity')->all())->toBe(['RES-W3-1', 'RES-W3-2', 'RES-W3-3', 'RES-W3-4'])
        ->and($deliveries[0]['payload']['data'])->toEqual(['reservation_code' => 'RES-W3-1', 'total' => '100.00'])
        ->and(QueueWebhookDeliveries::type('LeadCreated'))->toBe('lead.created')
        ->and(QueueWebhookDeliveries::type('opportunity.won'))->toBe('opportunity.won');
});

it('la cancelación, el pago aplicado y el voucher emitido ya se escriben como eventos de webhook, una sola vez por pago', function () {
    $hook = w3Hook(['reservation.cancelled', 'payment.applied', 'voucher.issued']);
    $ids = withinTenant(tenantA(), fn () => [
        'reservation' => (string) DB::table('booking_reservations')->whereNull('deleted_at')->orderBy('code')->value('id'),
        'payment' => (string) DB::table('fin_payments')->whereNotNull('reservation_id')->orderBy('code')->value('id'),
        'voucher' => (string) DB::table('ops_vouchers')->orderBy('code')->value('id'),
    ]);

    withinTenant(tenantA(), function () use ($ids): void {
        ReservationCancelled::dispatch($ids['reservation']);
        PaymentApplied::dispatch($ids['payment']);
        PaymentApplied::dispatch($ids['payment']);
        app(OperationalWebhooks::class)->voucherIssued($ids['voucher']);
    });

    $cancelled = w3Outbox('reservation.cancelled');
    $payments = w3Outbox('payment.applied');
    $vouchers = w3Outbox('voucher.issued');

    expect($cancelled)->toHaveCount(1)
        ->and($cancelled[0]['reservation_code'])->toBe(withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('id', $ids['reservation'])->value('code')))
        ->and($payments)->toHaveCount(1)
        ->and($payments[0]['amount'])->toMatch('/^\d+\.\d{2}$/')
        ->and($payments[0])->toHaveKeys(['code', 'reservation_code', 'currency', 'method'])
        ->and($vouchers)->toHaveCount(1)
        ->and($vouchers[0])->toHaveKeys(['code', 'reservation_code', 'service', 'service_date', 'provider']);

    w3Relay();

    expect(w3Deliveries($hook)->pluck('type')->all())->toBe(['reservation.cancelled', 'payment.applied', 'voucher.issued']);
});
