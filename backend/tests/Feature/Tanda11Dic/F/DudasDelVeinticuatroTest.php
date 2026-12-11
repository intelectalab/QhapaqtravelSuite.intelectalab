<?php

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Documents\Support\QuoteProposalSheet;
use App\Domain\Platform\Support\NotificationThrottler;
use App\Domain\Platform\Support\QuotaBrakeExemptions;
use App\Jobs\MarkB2bAgreementsExpired;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../JobsCanales/JobsCanalesHelpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake(canalesSideJobs());
    DB::connection('pgsql_platform')->table('platform_settings')->where('key', QuotaBrakeExemptions::KEY)->delete();
});

function tfdSwitch(string $key, bool $on): void
{
    withinTenant(tenantA(), function () use ($key, $on): void {
        $values = app(TenantSettings::class)->section('operations');
        $values[$key] = $on;
        DB::table('sys_settings')->updateOrInsert(['tenant_id' => (string) tenantA()->getKey(), 'section' => 'operations'], ['values' => json_encode($values), 'updated_at' => now()]);
    });
}

function tfdOffer(string $quoteCode, array $values = []): void
{
    withinTenant(tenantA(), fn () => DB::table('quote_external_offers')->insert([
        'quote_id' => rowOf('quote_quotes', $quoteCode)->id,
        'provider' => 'amadeus',
        'kind' => 'aereo',
        'offer_ref' => 'OFR-'.uniqid(),
        'summary' => 'Lima → Cusco · LA2025 · 10/12 06:10',
        'payload' => json_encode(['segments' => 1]),
        'net_amount' => '180.00',
        'sell_amount' => '215.00',
        'currency' => 'USD',
        'offer_expires_at' => now()->addDay(),
        'status' => 'cotizada',
        ...$values,
    ]));
}

it('freno al 100 %: por defecto sigue dejando pasar seguridad, invitaciones y ARCO, y no las incidencias críticas', function () {
    expect(NotificationThrottler::exempt('seguridad.mfa_codigo'))->toBeTrue()
        ->and(NotificationThrottler::exempt('usuario.invitado'))->toBeTrue()
        ->and(NotificationThrottler::exempt('arco.solicitud'))->toBeTrue()
        ->and(NotificationThrottler::exempt('incidencia.critica'))->toBeFalse()
        ->and(NotificationThrottler::exempt('reserva.confirmada'))->toBeFalse()
        ->and(NotificationThrottler::exempt(null))->toBeFalse();
});

it('freno al 100 %: la consola cambia las excepciones, el cambio se audita por aviso y el freno lo respeta', function () {
    actingAsPlatform();

    $shown = $this->getJson('/api/v1/platform/settings/quota-brake')->assertOk()->json('data.exemptions');
    expect(collect($shown)->pluck('exempt', 'key')->all())->toBe(['seguridad' => true, 'invitaciones' => true, 'arco' => true, 'incidencias' => false]);

    $saved = $this->putJson('/api/v1/platform/settings/quota-brake', ['exempt' => ['seguridad', 'incidencias']])->assertOk()->json('data.exemptions');
    expect(collect($saved)->pluck('exempt', 'key')->all())->toBe(['seguridad' => true, 'invitaciones' => false, 'arco' => false, 'incidencias' => true])
        ->and(NotificationThrottler::exempt('incidencia.critica'))->toBeTrue()
        ->and(NotificationThrottler::exempt('usuario.invitado'))->toBeFalse()
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', 'Freno de avisos al 100 %')->count())->toBe(3);

    expect($this->putJson('/api/v1/platform/settings/quota-brake', ['exempt' => ['seguridad', 'incidencias']]))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/settings/quota-brake', ['exempt' => ['todo']])->assertUnprocessable()->assertJsonValidationErrors('exempt.0');
});

it('freno al 100 %: sin sesión de consola no se lee ni se cambia', function () {
    $this->getJson('/api/v1/platform/settings/quota-brake')->assertUnauthorized();
    $this->putJson('/api/v1/platform/settings/quota-brake', ['exempt' => []])->assertUnauthorized();
});

it('convenio B2B: apagado solo avisa por la campana; encendido también envía correo a los usuarios de la agencia', function () {
    lockScheduledJobs();
    $agencyId = (string) seedUser('U13')->agency_id;
    withinTenant(tenantA(), fn () => DB::table('channel_b2b_agencies')->where('id', $agencyId)->update(['valid_to' => Carbon::parse(BUSINESS_TODAY)->addDays(20)->toDateString(), 'status' => 'activa']));

    canalesJobRun(new MarkB2bAgreementsExpired);
    $emails = fn () => withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', 'b2b.convenio_por_vencer_30')->where('channel', 'email')->where('source_id', $agencyId)->get(['recipient_address', 'audience', 'subject']));
    expect($emails())->toHaveCount(0);

    withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', 'b2b.convenio_por_vencer_30')->where('source_id', $agencyId)->delete());
    tfdSwitch('b2b_agreement_email', true);
    canalesJobRun(new MarkB2bAgreementsExpired);

    $sent = $emails();
    expect($sent)->not->toBeEmpty()
        ->and($sent->pluck('recipient_address')->all())->toContain((string) seedUser('U13')->email)
        ->and($sent->first()->audience)->toBe('agency')
        ->and($sent->first()->subject)->toContain('Tu convenio está por vencer');
});

it('aéreo y hotel: apagado no salen en el enlace del cliente ni en el PDF; encendido salen las vigentes, no las vencidas', function () {
    actingAsSeed('U03');
    $code = $this->postJson('/api/v1/quotes', [
        'client_code' => 'CLI-0012',
        'title' => 'Cusco con vuelo',
        'currency' => 'USD',
        'travel_from' => '2026-12-10',
        'travel_to' => '2026-12-12',
        'pax_adt' => 2,
        'items' => [['product_code' => 'CUS-MAPI-FD', 'date' => '2026-12-10', 'qty' => 1, 'pax' => 2, 'segment' => 'Adulto', 'unit_price' => '600']],
    ])->assertCreated()->json('data.code');
    $url = (string) $this->postJson("/api/v1/quotes/{$code}/send", ['channels' => ['Portal']], critical((int) rowOf('quote_quotes', $code)->lock_version))->assertOk()->json('data.url');
    $token = substr($url, strrpos($url, '/') + 1);
    tfdOffer($code);
    tfdOffer($code, ['kind' => 'hotel', 'summary' => 'Hotel vencido', 'offer_expires_at' => now()->subHour()]);
    $versionId = (string) rowOf('quote_quotes', $code)->current_version_id;

    expect($this->getJson('/api/v1/public/quotes/'.$token)->assertOk()->json('data.external_offers'))->toBe([])
        ->and(withinTenant(tenantA(), fn () => app(QuoteProposalSheet::class)->draft($versionId)->data['external_offers']))->toBe([]);

    tfdSwitch('quote_offers_in_documents', true);

    $offers = $this->getJson('/api/v1/public/quotes/'.$token)->assertOk()->json('data.external_offers');
    $pdf = withinTenant(tenantA(), fn () => app(QuoteProposalSheet::class)->draft($versionId)->data['external_offers']);

    expect($offers)->toHaveCount(1)
        ->and($offers[0])->toMatchArray(['kind' => 'aereo', 'kind_label' => 'Aéreo', 'amount' => '215.00', 'currency' => 'USD', 'issued' => false])
        ->and(json_encode($offers))->not->toContain('180.00')
        ->and($pdf)->toHaveCount(1)
        ->and($pdf[0]['kind'])->toBe('Aéreo')
        ->and($pdf[0]['note'])->toContain('Precio vigente hasta el');
});

it('el pasajero también ejerce sus derechos ARCO: el caso nombra al pasajero y solo ve sus propias solicitudes', function () {
    actingAsSeed('U14');
    $this->postJson('/api/v1/public/me/arco-requests', ['type' => 'acceso', 'detail' => 'Quiero una copia de los datos de mi cuenta.'], critical())->assertOk();

    actingAsSeed('U15');
    $data = $this->postJson('/api/v1/public/me/arco-requests', ['type' => 'rectificacion', 'detail' => 'Mi pasaporte figura con un dígito equivocado.'], critical())->assertOk()->json('data');
    $case = withinTenant(tenantA(), fn () => DB::table('crm_cases')->where('code', $data['code'])->first(['subject', 'created_by', 'type_code']));
    $passenger = seedUser('U15');

    expect($case->type_code)->toBe('arco')
        ->and($case->subject)->toContain('pasajero '.$passenger->name)
        ->and((string) $case->created_by)->toBe((string) $passenger->getKey());

    $profile = $this->getJson('/api/v1/portal/client/profile')->assertOk()->json('data');
    expect($profile['editable'])->toBeFalse()
        ->and(collect($profile['arco_requests'])->pluck('code')->all())->toBe([$data['code']]);
});
