<?php

use App\Domain\Marketing\Support\CampaignTracking;
use App\Domain\Shared\Money\Decimal;
use App\Jobs\SendAutomationMessages;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    withinTenant(tenantA(), fn () => DB::table('sys_settings')->updateOrInsert(['tenant_id' => tenantA()->getKey(), 'section' => 'mkt_automations'], ['values' => json_encode(['quiet_hours' => false]), 'updated_at' => now()]));
});

function h3Tenant(): string
{
    return (string) tenantA()->getKey();
}

function h3Audited(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function h3TwoTouches(): array
{
    return withinTenant(tenantA(), function (): array {
        $client = DB::table('crm_clients')->whereNull('deleted_at')->whereNotNull('email')->orderBy('code')->first(['id', 'email']);
        $older = DB::table('mkt_campaigns')->where('code', 'CMP-0008')->value('id');
        $newer = DB::table('mkt_campaigns')->where('code', 'CMP-0009')->value('id');
        DB::table('mkt_campaigns')->where('id', $older)->update(['status' => 'enviada', 'sent_at' => Carbon::now()->subDays(10)]);
        DB::table('mkt_campaigns')->where('id', $newer)->update(['status' => 'enviada', 'sent_at' => Carbon::now()->subDays(5)]);

        foreach ([$older, $newer] as $campaign) {
            $key = ['campaign_id' => $campaign, 'subject_type' => 'client', 'subject_id' => $client->id];
            DB::table('mkt_campaign_recipients')->where($key)->exists()
                ? DB::table('mkt_campaign_recipients')->where($key)->update(['status' => 'entregado', 'delivered_at' => now()])
                : DB::table('mkt_campaign_recipients')->insert(['id' => (string) Str::uuid7(), ...$key, 'address' => $client->email, 'status' => 'entregado', 'delivered_at' => now()]);
        }

        $reservation = DB::table('booking_reservations')->whereNull('deleted_at')->whereNotIn('status', ['borrador', 'cancelada'])->orderBy('code')->first(['id', 'code', 'total_amount', 'fx_rate']);
        DB::table('booking_reservations')->where('id', $reservation->id)->update(['client_id' => $client->id, 'quote_id' => null, 'created_at' => Carbon::now()->subDays(2)]);

        return ['reservation' => $reservation, 'client' => $client];
    });
}

it('atribuye la reserva solo a la última campaña recibida, con el ingreso en soles exacto', function () {
    actingAsSeed('U01');
    ['reservation' => $reservation] = h3TwoTouches();

    $newer = $this->getJson('/api/v1/marketing/campaigns/CMP-0009')->assertOk()->json('data');
    $older = $this->getJson('/api/v1/marketing/campaigns/CMP-0008')->assertOk()->json('data');
    $pen = (string) Decimal::round2(Decimal::of($reservation->total_amount)->multipliedBy(Decimal::of($reservation->fx_rate)));

    expect(collect($newer['attribution']['items'])->pluck('code')->all())->toContain($reservation->code)
        ->and(collect($older['attribution']['items'])->pluck('code')->all())->not->toContain($reservation->code)
        ->and(collect($newer['attribution']['items'])->firstWhere('code', $reservation->code)['total_pen'])->toBe($pen)
        ->and($newer['attribution']['revenue'])->toMatch('/^\d+\.\d{2}$/')
        ->and($newer['totals']['window_days'])->toBe(30)
        ->and($newer['totals'])->toHaveKeys(['sent', 'delivered', 'bounced', 'complaints', 'unsubscribed', 'opens', 'clicks', 'links', 'rates']);

    $this->putJson('/api/v1/marketing/measurement', ['attribution_days' => 1])->assertOk()->assertJsonPath('data.values.attribution_days', 1);
    $narrow = $this->getJson('/api/v1/marketing/campaigns/CMP-0009')->assertOk()->json('data.attribution.items');
    expect(collect($narrow)->pluck('code')->all())->not->toContain($reservation->code);
});

it('el píxel separa las aperturas automáticas y cuenta los totales de aperturas y clics', function () {
    actingAsSeed('U01');
    $recipient = withinTenant(tenantA(), fn () => DB::table('mkt_campaign_recipients as r')->join('mkt_campaigns as c', 'c.id', '=', 'r.campaign_id')->where('c.code', 'CMP-0008')->orderBy('r.id')->first(['r.id']));
    withinTenant(tenantA(), fn () => DB::table('mkt_campaign_recipients')->whereIn('campaign_id', DB::table('mkt_campaigns')->where('code', 'CMP-0008')->select('id'))->update(['opened_at' => null, 'clicked_at' => null]));
    $path = (string) parse_url(CampaignTracking::openUrl(h3Tenant(), (string) $recipient->id), PHP_URL_PATH);

    $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get($path)->assertOk();
    expect(withinTenant(tenantA(), fn () => DB::table('mkt_campaign_recipients')->where('id', $recipient->id)->value('opened_at')))->toBeNull();

    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Thunderbird/128.0'])->get($path)->assertOk();
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Thunderbird/128.0'])->get($path)->assertOk();

    $totals = $this->getJson('/api/v1/marketing/campaigns/CMP-0008')->assertOk()->json('data.totals');
    expect($totals['opens']['automated'])->toBe(1)
        ->and($totals['opens']['total'])->toBe(2)
        ->and($totals['opens']['unique'])->toBe(1)
        ->and(withinTenant(tenantA(), fn () => DB::table('mkt_campaign_recipients')->where('id', $recipient->id)->value('opened_at')))->not->toBeNull();
});

it('los enlaces firmados de automatizaciones y recuperación registran apertura y clic y redirigen solo a sus enlaces', function () {
    $enrollment = withinTenant(tenantA(), function (): object {
        $row = DB::table('mkt_automation_enrollments')->where('status', 'enviado')->orderBy('processed_at')->first();
        DB::table('mkt_automation_enrollments')->where('id', $row->id)->update(['delivery_status' => 'enviado', 'links' => json_encode(['https://andestravel.pe/ofertas']), 'opened_at' => null, 'clicked_at' => null, 'delivered_at' => null]);

        return $row;
    });

    $open = (string) parse_url(CampaignTracking::messageOpenUrl('a', h3Tenant(), (string) $enrollment->id), PHP_URL_PATH);
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh) AppleWebKit/605'])->get($open)->assertOk()->assertHeader('Content-Type', 'image/gif');

    $click = (string) parse_url(CampaignTracking::messageClickUrl('a', h3Tenant(), (string) $enrollment->id, 0), PHP_URL_PATH);
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh) AppleWebKit/605'])->get($click)->assertRedirect('https://andestravel.pe/ofertas');

    $after = withinTenant(tenantA(), fn () => DB::table('mkt_automation_enrollments')->where('id', $enrollment->id)->first());
    expect($after->opened_at)->not->toBeNull()->and($after->clicked_at)->not->toBeNull()->and($after->delivery_status)->toBe('entregado');

    expect($this->get((string) parse_url(CampaignTracking::messageClickUrl('a', h3Tenant(), (string) $enrollment->id, 3), PHP_URL_PATH)))->toBeApiError(404);
    expect($this->get('/api/v1/public/messages/click/r.'.h3Tenant().'.'.$enrollment->id.'.0.'.str_repeat('0', 64)))->toBeApiError(404);
    $this->get('/api/v1/public/messages/open/token-falso')->assertOk()->assertHeader('Content-Type', 'image/gif');
});

it('las automatizaciones muestran su embudo y conversiones, y el envío guarda el estado por mensaje', function () {
    actingAsSeed('U01');
    $overview = $this->getJson('/api/v1/marketing/automations')->assertOk()->json('data');
    $welcome = collect($overview['automations'])->firstWhere('key', 'welcome');

    expect($overview['summary'])->toHaveKeys(['sent', 'delivered', 'opened', 'clicked', 'conversions', 'revenue', 'rates'])
        ->and($overview['summary']['revenue'])->toMatch('/^\d+\.\d{2}$/')
        ->and($welcome['metrics'])->toHaveKeys(['enrolled', 'sent', 'suppressed', 'measured', 'delivered', 'opened', 'clicked', 'conversions', 'revenue'])
        ->and($welcome['metrics']['sent'])->toBe(withinTenant(tenantA(), fn () => DB::table('mkt_automation_enrollments')->where('automation_id', idOf('mkt_automations', 'AUT-01'))->where('status', 'enviado')->count()))
        ->and(collect($overview['automations'])->firstWhere('key', 'pretrip')['metrics']['conversions'])->toBeNull();

    Queue::fake();
    $this->postJson('/api/v1/marketing/automations/AUT-01/run', [], critical())->assertOk();
    $job = Queue::pushed(SendAutomationMessages::class)->first();
    mergeTenantSetting('marketing', ['own_tracking' => 'siempre']);
    withinTenant(tenantA(), fn () => app()->call([$job, 'handle']));

    $rows = withinTenant(tenantA(), fn () => DB::table('mkt_automation_enrollments')->whereIn('id', collect($job->recipients)->pluck('enrollment_id'))->get());
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('delivery_status')->unique()->all())->toBe(['enviado'])
        ->and($rows->every(fn (object $row): bool => $row->address !== null && str_starts_with((string) $row->provider_message_id, 'FAKE-MSG-') && $row->sent_at !== null))->toBeTrue();
});

it('recuperación muestra el embudo de carritos y el ingreso recuperado en soles', function () {
    actingAsSeed('U01');
    $overview = $this->getJson('/api/v1/marketing/recovery-flows')->assertOk()->json('data');
    $expected = withinTenant(tenantA(), fn () => DB::table('mkt_recovery_attempts as a')->join('booking_reservations as r', 'r.id', '=', 'a.recovered_reservation_id')->where('a.status', 'recuperado')->get(['r.total_amount', 'r.fx_rate'])
        ->reduce(fn ($carry, object $row) => $carry->plus(Decimal::round2(Decimal::of($row->total_amount)->multipliedBy(Decimal::of($row->fx_rate)))), Decimal::of('0')));

    expect($overview['funnels']['cart'])->toHaveKeys(['abandoned', 'identified', 'contacted', 'opened', 'clicked', 'recovered', 'revenue', 'rates'])
        ->and($overview['funnels']['quote'])->toHaveKeys(['abandoned', 'contacted', 'recovered', 'revenue'])
        ->and($overview['funnels']['abandoned_minutes'])->toBe(60)
        ->and($overview['kpis']['recovered_amount'])->toBe((string) Decimal::round2($expected))
        ->and(collect($overview['flows'])->every(fn (array $flow): bool => is_array($flow['steps'])))->toBeTrue();
});

it('los ajustes de medición se guardan con auditoría, validan rangos y versiones, y solo los ve quien gestiona marketing', function () {
    actingAsSeed('U01');
    $current = $this->getJson('/api/v1/marketing/measurement')->assertOk()->json('data');
    expect($current['values'])->toBe(['attribution_days' => 30, 'own_tracking' => 'correo_agencia', 'automated_opens' => 'separar', 'soft_bounce_limit' => 3, 'cart_abandoned_minutes' => 60]);

    $saved = $this->putJson('/api/v1/marketing/measurement', ['own_tracking' => 'siempre', 'soft_bounce_limit' => 5, 'lock_version' => $current['lock_version']])->assertOk()->json('data');
    expect($saved['changed'])->toBe(['own_tracking', 'soft_bounce_limit'])
        ->and(h3Audited(['entity' => 'Configuración', 'entity_id' => 'marketing.own_tracking', 'action' => 'actualizar']))->toBeTrue();

    expect($this->putJson('/api/v1/marketing/measurement', ['attribution_days' => 120]))->toBeApiError(422);
    expect($this->putJson('/api/v1/marketing/measurement', ['soft_bounce_limit' => 5]))->toBeApiError(422, 'CFG-BR-01');
    expect($this->putJson('/api/v1/marketing/measurement', ['soft_bounce_limit' => 4, 'lock_version' => $current['lock_version']]))->toBeApiError(409, 'VERSION_CONFLICT');

    actingAsSeed('U03');
    $this->getJson('/api/v1/marketing/measurement')->assertForbidden()->assertJsonPath('required_permissions', ['marketing.campaigns.manage']);
    $this->putJson('/api/v1/marketing/measurement', ['attribution_days' => 10])->assertForbidden();
});

it('desbloquear una dirección la devuelve a la audiencia y queda auditado', function () {
    actingAsSeed('U01');
    $id = withinTenant(tenantA(), function (): string {
        $id = (string) Str::uuid7();
        DB::table('mkt_email_blocks')->insert(['id' => $id, 'address' => 'rebote@example.com', 'reason' => 'rebote', 'blocked_at' => now(), 'last_event_at' => now()]);

        return $id;
    });

    expect(collect($this->getJson('/api/v1/marketing/measurement')->assertOk()->json('data.blocks'))->pluck('address')->all())->toContain('rebote@example.com');
    $this->deleteJson("/api/v1/marketing/email-blocks/{$id}")->assertNoContent();
    expect($this->deleteJson("/api/v1/marketing/email-blocks/{$id}"))->toBeApiError(404)
        ->and(h3Audited(['entity' => 'Correo bloqueado', 'action' => 'desbloquear']))->toBeTrue();
});
