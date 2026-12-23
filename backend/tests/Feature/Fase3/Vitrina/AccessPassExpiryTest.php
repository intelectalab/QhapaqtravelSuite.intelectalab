<?php

use App\Domain\Platform\Support\ReadOnlyWindow;
use App\Domain\Shared\Jobs\JobCatalog;
use App\Jobs\AccessPassReminder;
use App\Jobs\ExpireAccessPasses;
use App\Jobs\RenewSubscriptions;
use App\Jobs\SendPlainMail;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    lockPlatformBilling();
    passDb()->table('platform_access_passes')->where('status', 'activo')->update(['status' => 'revocado']);
});

function passDb(): ConnectionInterface
{
    return DB::connection('pgsql_platform');
}

function passClock(string $moment): void
{
    $now = CarbonImmutable::parse($moment, 'America/Lima');
    Carbon::setTestNow($now);
    CarbonImmutable::setTestNow($now);
}

function passRun(string $class): string
{
    $job = new $class;
    $job->handle();

    return (string) $job->runResult;
}

function passFor(string $tenant): string
{
    actingAsPlatform();

    return test()->postJson('/api/v1/platform/access-passes', ['tenant' => $tenant, 'days' => 30, 'price' => 0, 'features' => ['module.cms'], 'reason' => 'Prueba de vencimiento', 'convert_to' => 'starter'], critical())->assertOk()->json('data.code');
}

function passWithoutSubscription(string $tenant): void
{
    passDb()->table('subscriptions')->where('tenant_id', tenantByCode($tenant)->getKey())->update(['status' => 'canceled', 'current_period_start' => '2026-01-01', 'current_period_end' => '2026-02-01']);
}

it('VT-06: el pase sigue activo su último día y vence al siguiente, con aviso y plan sugerido', function () {
    Queue::fake([SendPlainMail::class]);
    $code = passFor('TNT-0003');
    $tenantId = (string) tenantByCode('TNT-0003')->getKey();

    passClock('2026-10-29 00:20:00');
    passRun(ExpireAccessPasses::class);
    expect(passDb()->table('platform_access_passes')->where('code', $code)->value('status'))->toBe('activo');

    passClock('2026-10-30 00:20:00');
    expect(passRun(ExpireAccessPasses::class))->toContain('1 pase vencido')
        ->and(passDb()->table('platform_access_passes')->where('code', $code)->value('status'))->toBe('vencido')
        ->and(passDb()->table('feature_overrides')->where('reason', "Pase {$code}")->exists())->toBeFalse()
        ->and(passDb()->table('audit_events')->where(['entity' => 'Pase', 'entity_id' => $code, 'action' => 'vencer'])->exists())->toBeTrue();
    Queue::assertPushed(SendPlainMail::class, 1);
});

it('VT-06: una agencia con el pase vencido puede recibir otro', function () {
    passFor('TNT-0003');
    passClock('2026-10-30 09:00:00');
    passRun(ExpireAccessPasses::class);

    expect(passFor('TNT-0003'))->toStartWith('PASE-');
});

it('VT-06: con suscripción vigente el fin del pase no pone a la agencia en solo lectura', function () {
    passFor('TNT-0003');
    passDb()->table('subscriptions')->where('tenant_id', tenantByCode('TNT-0003')->getKey())->update(['status' => 'active']);
    passClock('2026-10-30 09:00:00');
    passRun(ExpireAccessPasses::class);

    expect(ReadOnlyWindow::state((string) tenantByCode('TNT-0003')->getKey()))->toBeNull();
});

it('VT-06: sin suscripción queda 15 días en solo lectura y después se suspende una sola vez', function () {
    passWithoutSubscription('TNT-0003');
    passFor('TNT-0003');
    $tenant = tenantByCode('TNT-0003');
    $tenant->forceFill(['status' => 'activo'])->save();

    passClock('2026-10-30 00:20:00');
    passRun(ExpireAccessPasses::class);
    expect(ReadOnlyWindow::state((string) $tenant->getKey()))->toBe(['until' => '2026-11-13', 'reason' => 'pass']);

    passClock('2026-11-13 00:20:00');
    passRun(ExpireAccessPasses::class);
    expect(tenantByCode('TNT-0003')->isSuspended())->toBeFalse();

    passClock('2026-11-14 00:20:00');
    expect(passRun(ExpireAccessPasses::class))->toContain('1 agencia suspendida')
        ->and(tenantByCode('TNT-0003')->isSuspended())->toBeTrue();

    tenantByCode('TNT-0003')->forceFill(['status' => 'activo', 'suspend_reason' => null, 'suspended_at' => null])->save();
    passRun(ExpireAccessPasses::class);
    expect(tenantByCode('TNT-0003')->isSuspended())->toBeFalse();
});

it('VT-06: si la tarea corre tarde, la agencia conserva sus 15 días completos desde el aviso', function () {
    passWithoutSubscription('TNT-0003');
    passFor('TNT-0003');
    tenantByCode('TNT-0003')->forceFill(['status' => 'activo'])->save();

    passClock('2026-12-20 00:20:00');
    passRun(ExpireAccessPasses::class);

    expect(tenantByCode('TNT-0003')->isSuspended())->toBeFalse()
        ->and(ReadOnlyWindow::until((string) tenantByCode('TNT-0003')->getKey()))->toBe('2027-01-03');
});

it('un pase vigente levanta la solo lectura de una suscripción terminada', function () {
    $tenantId = (string) tenantByCode('TNT-0003')->getKey();
    passDb()->table('subscriptions')->where('tenant_id', $tenantId)->update(['status' => 'canceled', 'current_period_start' => '2026-08-20', 'current_period_end' => '2026-09-20']);
    expect(ReadOnlyWindow::until($tenantId))->not->toBeNull();

    passFor('TNT-0003');

    expect(ReadOnlyWindow::until($tenantId))->toBeNull();
});

it('la renovación de suscripciones no suspende a una agencia con pase vigente', function () {
    passWithoutSubscription('TNT-0003');
    passFor('TNT-0003');
    tenantByCode('TNT-0003')->forceFill(['status' => 'activo'])->save();

    passRun(RenewSubscriptions::class);

    expect(tenantByCode('TNT-0003')->isSuspended())->toBeFalse();
});

it('avisa 7, 3 y 1 día antes del fin del pase', function (string $day, int $sent) {
    Queue::fake([SendPlainMail::class]);
    passFor('TNT-0003');
    passClock("{$day} 09:00:00");
    passRun(AccessPassReminder::class);

    Queue::assertPushed(SendPlainMail::class, $sent);
})->with([['2026-10-21', 0], ['2026-10-22', 1], ['2026-10-25', 0], ['2026-10-26', 1], ['2026-10-28', 1], ['2026-10-29', 0]]);

it('las dos tareas de pases están en el catálogo de la plataforma', function () {
    expect(JobCatalog::forClass(ExpireAccessPasses::class)['queue'])->toBe('default')
        ->and(JobCatalog::forClass(AccessPassReminder::class)['queue'])->toBe('notifications');
});
