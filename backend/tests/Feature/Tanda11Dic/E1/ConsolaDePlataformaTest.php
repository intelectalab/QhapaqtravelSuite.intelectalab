<?php

use App\Domain\Platform\Support\PlanPriceLock;
use App\Domain\Platform\Support\PlatformInvoicer;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    lockPlatformBilling();
    Queue::fake();
});

function e1Subscription(): object
{
    return DB::connection('pgsql_platform')->table('subscriptions')->where('tenant_id', tenantA()->getKey())->where('status', '<>', 'canceled')->first();
}

function e1PlanBody(object $plan, array $overrides = []): array
{
    $limits = DB::connection('pgsql_platform')->table('plan_limits')->where('plan_id', $plan->id)->pluck('value', 'metric')->all();

    return ['price_month' => (float) $plan->price_month, 'price_year' => (float) $plan->price_year, 'trial_days' => (int) $plan->trial_days, 'support_level' => $plan->support_level, 'limits' => $limits, ...$overrides];
}

it('duda 6: la consola decide si las compras de pago único se cobran durante la prueba y lo audita', function () {
    actingAsPlatform();

    $this->getJson('/api/v1/platform/trials')->assertOk()->assertJsonPath('data.trial_purchases', 'cobrar');
    $this->patchJson('/api/v1/platform/trial-purchases', ['mode' => 'bloquear'])->assertOk()->assertJsonPath('data.mode', 'bloquear');
    $this->getJson('/api/v1/platform/trials')->assertOk()->assertJsonPath('data.trial_purchases', 'bloquear');

    $this->patchJson('/api/v1/platform/trial-purchases', ['mode' => 'regalar'])->assertStatus(422)->assertJsonValidationErrors('mode');

    expect(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Facturación', 'entity_id' => 'compras_en_prueba'])->exists())->toBeTrue();
});

it('duda 6: con «Al activar el plan» la agencia en prueba no compra paquetes de pago único', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    actingAsPlatform();
    $this->patchJson('/api/v1/platform/trial-purchases', ['mode' => 'bloquear'])->assertOk();
    $db = DB::connection('pgsql_platform');
    $db->table('subscriptions')->where('tenant_id', tenantA()->getKey())->where('status', '<>', 'canceled')
        ->update(['status' => 'trialing', 'plan_id' => $db->table('plans')->where('code', 'professional')->value('id'), 'trial_ends_at' => Carbon::today('America/Lima')->addDays(10)->toDateString()]);
    actingAsSeed('U01');

    expect($this->postJson('/api/v1/cms/ai/packs/IA-CONT-EXTRA-200/purchase', [], critical()))->toBeApiError(422, 'TRIAL_PURCHASE_BLOCKED');
});

it('PLN-BR-02: si sube el precio del plan, las suscripciones conservan el anterior 30 días, se avisa y se audita', function () {
    actingAsPlatform();
    $subscription = e1Subscription();
    $db = DB::connection('pgsql_platform');
    $plan = $db->table('plans')->where('id', $subscription->plan_id)->first();
    $oldMonth = (string) $plan->price_month;

    $this->putJson("/api/v1/platform/plans/{$plan->code}", e1PlanBody($plan, ['price_month' => (float) $plan->price_month + 50, 'price_year' => (float) $plan->price_year + 500]))->assertOk();
    $locked = e1Subscription();

    expect(substr((string) $locked->price_locked_until, 0, 10))->toBe(Carbon::today('America/Lima')->addDays(PlanPriceLock::NOTICE_DAYS)->toDateString())
        ->and((string) $locked->locked_price_month)->toBe($oldMonth)
        ->and($db->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Plan', 'action' => 'cambio_condiciones'])->exists())->toBeTrue();

    $fresh = $db->table('plans')->where('id', $plan->id)->first();
    $within = Carbon::today('America/Lima')->addDays(10);
    $after = Carbon::today('America/Lima')->addDays(PlanPriceLock::NOTICE_DAYS + 1);

    expect((string) PlanPriceLock::price($locked, $fresh, 'monthly', $within))->toBe($oldMonth)
        ->and(PlanPriceLock::price($locked, $fresh, 'monthly', $after))->toBeNull()
        ->and((string) app(PlatformInvoicer::class)->price($fresh, 'monthly'))->toBe(number_format((float) $oldMonth + 50, 2, '.', ''));
});

it('PLN-BR-02: cambiar solo los límites no congela precios', function () {
    actingAsPlatform();
    $subscription = e1Subscription();
    DB::connection('pgsql_platform')->table('subscriptions')->where('id', $subscription->id)->update(['price_locked_until' => null, 'locked_price_month' => null, 'locked_price_year' => null]);
    $plan = DB::connection('pgsql_platform')->table('plans')->where('id', $subscription->plan_id)->first();

    $this->putJson("/api/v1/platform/plans/{$plan->code}", e1PlanBody($plan, ['trial_days' => 21]))->assertOk();

    expect(e1Subscription()->price_locked_until)->toBeNull();
});
