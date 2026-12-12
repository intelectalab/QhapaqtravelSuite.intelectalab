<?php

use App\Domain\Admin\Support\ApiCallCounter;
use App\Domain\Admin\Support\ApiKeyUsage;
use App\Domain\Admin\Support\ApiQuota;
use App\Domain\Admin\Support\CacheApiCallCounter;
use App\Domain\Admin\Support\RedisApiCallCounter;
use App\Jobs\ConsolidateUsage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    lockPlatformBilling();
    Carbon::setTestNow(Carbon::now('America/Lima')->setTime(10, 0));
});

afterEach(function () {
    Carbon::setTestNow();
});

function h2Key(): array
{
    $token = 'qts_live_'.Str::random(32);
    $id = (string) Str::uuid7();
    DB::connection('pgsql_platform')->table('integration_api_keys')->insert([
        'id' => $id,
        'tenant_id' => tenantA()->getKey(),
        'code' => 'KEY-'.Str::upper(Str::random(5)),
        'name' => 'ERP de la cuota diaria',
        'environment' => 'live',
        'prefix' => substr($token, 0, 13),
        'last4' => substr($token, -4),
        'token_hash' => hash('sha256', $token),
        'scopes' => '{"catalog:read"}',
        'status' => 'active',
    ]);
    RateLimiter::clear("api-key:{$id}");

    return ['token' => $token, 'id' => $id];
}

function h2Call(string $token): TestResponse
{
    app('auth')->forgetGuards();

    return test()->getJson('/api/v1/catalog/products', ['Authorization' => 'Bearer '.$token]);
}

function h2Limit(?int $value, bool $hard = true): void
{
    DB::connection('pgsql_platform')->table('plan_limits')->where('plan_id', tenantA()->plan_id)->where('metric', ApiQuota::METRIC)->update(['value' => $value, 'hard' => $hard]);
    app(ApiQuota::class)->forget((string) tenantA()->getKey());
}

function h2Redis(): mixed
{
    return Redis::connection((string) config('cache.stores.redis.connection', 'cache'));
}

function h2Day(): string
{
    return Carbon::now('America/Lima')->format('Ymd');
}

function h2Date(): string
{
    return Carbon::now('America/Lima')->toDateString();
}

function h2Pending(string $tenant): int
{
    return (int) h2Redis()->get(RedisApiCallCounter::tenantKey($tenant, h2Day()));
}

it('SUB-BR-04 / spec 13 §8.3: cada llamada suma en Redis el contador del día de la agencia y de la llave, con vencimiento al cierre del día en Lima', function () {
    $tenant = (string) tenantA()->getKey();
    $key = h2Key();
    h2Limit(null);
    $events = DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->count();
    $before = h2Pending($tenant);

    h2Call($key['token'])->assertOk();
    h2Call($key['token'])->assertOk();

    expect(h2Pending($tenant))->toBe($before + 2)
        ->and((int) h2Redis()->get(RedisApiCallCounter::keyKey($key['id'], h2Day())))->toBe(2)
        ->and(DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->count())->toBe($events);

    $left = 14 * 3600;

    expect(abs((int) h2Redis()->ttl(RedisApiCallCounter::tenantKey($tenant, h2Day())) - ($left + ApiQuota::TENANT_GRACE_DAYS * 86400)))->toBeLessThanOrEqual(5)
        ->and(abs((int) h2Redis()->ttl(RedisApiCallCounter::keyKey($key['id'], h2Day())) - ($left + ApiQuota::KEY_KEEP_DAYS * 86400)))->toBeLessThanOrEqual(5);

    expect(app(ApiKeyUsage::class)->summary($key['id']))->toBe(['calls_30d' => 2, 'rejected_24h' => 0])
        ->and(app(ApiKeyUsage::class)->today($key['id']))->toBe(2);
});

it('SUB-BR-04: el 429 QUOTA_EXCEEDED llega al 100 % sumando lo guardado en Postgres y el contador de Redis, con cabeceras de cuota', function () {
    $tenant = (string) tenantA()->getKey();
    $key = h2Key();
    h2Limit(null);
    $used = app(ApiQuota::class)->used($tenant);
    h2Limit($used + 2);

    h2Call($key['token'])->assertOk()->assertHeader('X-Quota-Limit', (string) ($used + 2))->assertHeader('X-Quota-Remaining', '1')->assertHeader('X-RateLimit-Limit');
    h2Call($key['token'])->assertOk()->assertHeader('X-Quota-Remaining', '0');

    $blocked = h2Call($key['token']);
    expect($blocked)->toBeApiError(429, 'QUOTA_EXCEEDED');
    expect((int) $blocked->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and($blocked->headers->get('X-Quota-Reset'))->toBe((string) Carbon::now('America/Lima')->startOfMonth()->addMonth()->getTimestamp())
        ->and($blocked->json('details.used'))->toBe($used + 2)
        ->and(app(ApiKeyUsage::class)->summary($key['id'])['rejected_24h'])->toBe(1)
        ->and(app(ApiKeyUsage::class)->today($key['id']))->toBe(2);
});

it('spec 13 §8 usage:consolidate: vuelca el contador de Redis a Postgres una sola vez y el consumo del mes no cambia', function () {
    $tenant = (string) tenantA()->getKey();
    $key = h2Key();
    h2Limit(null);
    DB::connection('pgsql_platform')->table('usage_monthly')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->where('month', Carbon::now('America/Lima')->startOfMonth()->toDateString())->delete();
    h2Call($key['token'])->assertOk();
    h2Call($key['token'])->assertOk();
    h2Call($key['token'])->assertOk();
    $quota = app(ApiQuota::class);
    $used = $quota->used($tenant);
    $pending = h2Pending($tenant);
    $stored = (int) DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->where('day', h2Date())->whereNull('processed_at')->sum('value');

    expect($pending)->toBeGreaterThanOrEqual(3);

    expect($quota->flush())->toBeGreaterThanOrEqual($pending)
        ->and(h2Pending($tenant))->toBe(0)
        ->and((int) DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->where('day', h2Date())->whereNull('processed_at')->sum('value'))->toBe($stored + $pending)
        ->and($quota->used($tenant))->toBe($used)
        ->and($quota->flush())->toBe(0);

    h2Call($key['token'])->assertOk();
    (new ConsolidateUsage)->handle();

    expect(h2Pending($tenant))->toBe(0)
        ->and((int) DB::connection('pgsql_platform')->table('usage_counters')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->where('day', h2Date())->value('value'))->toBeGreaterThanOrEqual($pending + 1)
        ->and($quota->used($tenant))->toBe($used + 1)
        ->and(app(ApiKeyUsage::class)->summary($key['id'])['calls_30d'])->toBe(4);

    actingAsSeed('U01');
    $overview = $this->getJson('/api/v1/admin/api')->assertOk()->json('data');
    expect($overview['calls_month'])->toBe($used + 1)
        ->and($overview['calls_today'])->toBe(0);
});

it('spec 13 §8.3: si Redis falla, la llamada se cuenta en usage_events y la cuota sigue midiéndose', function () {
    $tenant = (string) tenantA()->getKey();
    $key = h2Key();
    h2Limit(null);
    app()->instance(ApiCallCounter::class, new class implements ApiCallCounter
    {
        public function hit(string $tenantId, string $keyId, string $day, int $tenantExpiresAt, int $keyExpiresAt): int
        {
            throw new RuntimeException('Redis no responde');
        }

        public function tenant(string $tenantId, array $days): int
        {
            throw new RuntimeException('Redis no responde');
        }

        public function key(string $keyId, array $days): int
        {
            return 0;
        }

        public function pending(string $day): array
        {
            return [];
        }

        public function consume(string $tenantId, string $day, int $value): void {}
    });
    app()->forgetInstance(ApiQuota::class);
    app()->forgetInstance(ApiKeyUsage::class);
    $before = (int) DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->sum('value');
    $used = app(ApiQuota::class)->used($tenant);

    h2Call($key['token'])->assertOk();

    expect((int) DB::connection('pgsql_platform')->table('usage_events')->where('tenant_id', $tenant)->where('metric', ApiQuota::METRIC)->sum('value'))->toBe($before + 1)
        ->and(app(ApiQuota::class)->used($tenant))->toBe($used + 1);
});

it('el contador con Cache cumple la misma interfaz cuando la caché no es Redis', function () {
    Cache::setDefaultDriver('array');
    $counter = new CacheApiCallCounter;
    $end = 3600;

    expect($counter->hit('t-1', 'k-1', '20261213', $end, $end))->toBe(1)
        ->and($counter->hit('t-1', 'k-2', '20261213', $end, $end))->toBe(2)
        ->and($counter->hit('t-2', 'k-3', '20261213', $end, $end))->toBe(1)
        ->and($counter->tenant('t-1', ['20261212', '20261213']))->toBe(2)
        ->and($counter->key('k-1', ['20261213']))->toBe(1)
        ->and($counter->pending('20261213'))->toBe(['t-1' => 2, 't-2' => 1]);

    $counter->consume('t-1', '20261213', 2);

    expect($counter->pending('20261213'))->toBe(['t-2' => 1]);
});
