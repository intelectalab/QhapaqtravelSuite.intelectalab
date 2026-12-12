<?php

use App\Domain\Admin\Support\ApiQuota;
use App\Domain\Catalog\Support\SitePhotoRule;
use App\Domain\Marketing\Support\CampaignTracking;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
});

function h6Rate(int $part, int $whole): ?float
{
    return $whole > 0 ? round($part / $whole * 100, 1) : null;
}

it('las aperturas y clics de una campaña nunca cuentan menos veces que personas, y los clics sin enlace se informan aparte', function () {
    actingAsSeed('U01');
    $tenant = (string) tenantA()->getKey();
    $second = withinTenant(tenantA(), function (): string {
        $campaign = DB::table('mkt_campaigns')->where('code', 'CMP-0008')->value('id');
        DB::table('mkt_campaigns')->where('id', $campaign)->update(['channel' => 'email', 'status' => 'enviada', 'sent_at' => Carbon::now()->subDay(), 'body' => 'Mira la oferta en https://andestravel.pe/ofertas antes del viernes.']);
        $ids = DB::table('mkt_campaign_recipients')->where('campaign_id', $campaign)->orderBy('id')->pluck('id');
        DB::table('mkt_campaign_recipients')->whereIn('id', $ids)->update(['status' => 'entregado', 'delivered_at' => now(), 'opened_at' => null, 'clicked_at' => null]);
        DB::table('mkt_tracking_events')->where('source', 'campaign')->whereIn('message_id', $ids)->delete();
        DB::table('mkt_campaign_recipients')->where('id', $ids[0])->update(['opened_at' => now(), 'clicked_at' => now()]);

        return (string) $ids[1];
    });

    $totals = $this->getJson('/api/v1/marketing/campaigns/CMP-0008')->assertOk()->json('data.totals');
    expect($totals['opens'])->toMatchArray(['unique' => 1, 'total' => 1])
        ->and($totals['clicks'])->toMatchArray(['unique' => 1, 'total' => 1, 'without_link' => 1])
        ->and($totals['links'][0]['people'])->toBe(0);

    $click = (string) parse_url(CampaignTracking::clickUrl($tenant, $second, 0), PHP_URL_PATH);
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Thunderbird/128.0'])->get($click)->assertRedirect('https://andestravel.pe/ofertas');

    $totals = $this->getJson('/api/v1/marketing/campaigns/CMP-0008')->assertOk()->json('data.totals');
    expect($totals['clicks'])->toMatchArray(['unique' => 2, 'total' => 2, 'without_link' => 1])
        ->and($totals['links'][0]['people'])->toBe(1)
        ->and($totals['opens']['unique'])->toBe(2)
        ->and($totals['opens']['total'])->toBeGreaterThanOrEqual($totals['opens']['unique']);
});

it('cada etapa del embudo de recuperación se mide sobre la etapa anterior de su propio embudo', function () {
    actingAsSeed('U01');
    $funnels = $this->getJson('/api/v1/marketing/recovery-flows')->assertOk()->json('data.funnels');

    foreach (['cart', 'quote'] as $key) {
        $funnel = $funnels[$key];
        expect($funnel['rates']['identify'])->toEqual(h6Rate($funnel['identified'], $funnel['abandoned']))
            ->and($funnel['rates']['contact'])->toEqual(h6Rate($funnel['contacted'], $funnel['identified']))
            ->and($funnel['rates']['recovery'])->toEqual(h6Rate($funnel['recovered'], $funnel['contacted']));
    }
});

it('la tarjeta del carrusel, su panel y la regla de publicación cuentan las mismas fotos, sin las del asistente sin guardar', function () {
    actingAsSeed('U01');
    $product = withinTenant(tenantA(), function (): object {
        $product = DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->orderBy('code')->first(['id', 'code']);
        DB::table('catalog_product_media')->insert(['id' => (string) Str::uuid7(), 'product_id' => $product->id, 'kind' => 'image', 'storage_path' => 'https://images.example.test/pendiente.jpg', 'alt_text' => 'Foto subida en el asistente', 'is_main' => false, 'is_visible' => true, 'sort_order' => 99, 'wizard_pending_at' => now()]);

        return $product;
    });

    $card = collect($this->getJson('/api/v1/catalog/carousels')->assertOk()->json('data.items'))->firstWhere('code', $product->code);
    $photos = collect($this->getJson('/api/v1/catalog/carousels/'.$product->code)->assertOk()->json('data.photos'));
    $rule = withinTenant(tenantA(), fn (): int => app(SitePhotoRule::class)->visible((string) $product->id));

    expect($photos->pluck('url')->all())->not->toContain('https://images.example.test/pendiente.jpg')
        ->and($card['total'])->toBe($photos->count())
        ->and($card['visible'])->toBe($photos->where('is_visible', true)->count())
        ->and($rule)->toBe($card['visible']);
});

it('el mes en curso del gráfico de llamadas suma lo consolidado y lo vivo en Redis', function () {
    lockPlatformBilling();
    Carbon::setTestNow(Carbon::now('America/Lima')->setTime(10, 0));
    $tenant = (string) tenantA()->getKey();
    $month = Carbon::now('America/Lima')->startOfMonth();
    $platform = DB::connection('pgsql_platform');
    $counted = (int) $platform->table('usage_counters')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->where('day', '>=', $month->toDateString())->sum('value');
    $platform->table('usage_monthly')->updateOrInsert(['tenant_id' => $tenant, 'metric' => ApiQuota::METRIC, 'month' => $month->toDateString()], ['value' => $counted + 500]);
    $quota = app(ApiQuota::class);
    $quota->forget($tenant);

    actingAsSeed('U01');
    $overview = $this->getJson('/api/v1/admin/api')->assertOk()->json('data');
    $current = collect($overview['calls_history'])->last();

    expect($overview['calls_month'])->toBeGreaterThanOrEqual($counted + 500)
        ->and($current['month'])->toBe($month->format('Y-m'))
        ->and($current['value'])->toBe($overview['calls_month']);

    $quota->hit($tenant, (string) Str::uuid7());
    $after = $this->getJson('/api/v1/admin/api')->assertOk()->json('data');

    expect($after['calls_month'])->toBe($overview['calls_month'] + 1)
        ->and(collect($after['calls_history'])->last()['value'])->toBe($overview['calls_month'] + 1);

    Carbon::setTestNow();
});
