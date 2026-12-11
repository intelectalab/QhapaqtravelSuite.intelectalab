<?php

declare(strict_types=1);

namespace App\Domain\Growth\Assistant;

use App\Domain\Iam\Models\User;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\AddonPurchases;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AssistantRequestPacks
{
    public const KEY = 'ai_request_packs';

    public const ADDON = 'ai_request_pack';

    public const ENTITY = 'Paquete de pedidos del asistente';

    public const DEFAULTS = [
        'starter' => ['requests' => 50, 'price' => '39.00'],
        'professional' => ['requests' => 250, 'price' => '99.00'],
        'enterprise' => ['requests' => 1000, 'price' => '299.00'],
    ];

    public const REQUESTS = [10, 10000];

    public function __construct(private readonly TenantContext $context) {}

    public function all(): array
    {
        $stored = PlatformSettings::read(self::KEY);

        return DB::connection('pgsql_platform')->table('plans')->orderBy('rank')->get(['id', 'code', 'name'])
            ->map(function (object $plan) use ($stored): array {
                $values = [...(self::DEFAULTS[$plan->code] ?? ['requests' => 100, 'price' => '49.00']), 'active' => false, ...(array) ($stored[$plan->code] ?? [])];

                return [
                    'plan_code' => (string) $plan->code,
                    'plan_name' => (string) $plan->name,
                    'requests' => (int) $values['requests'],
                    'price' => Decimal::toApi(Decimal::money((string) $values['price'])),
                    'currency' => 'PEN',
                    'active' => (bool) $values['active'],
                    'monthly_quota' => $this->monthlyQuota((string) $plan->id),
                    'updated_at' => $values['updated_at'] ?? null,
                ];
            })->values()->all();
    }

    public function update(string $planCode, int $requests, string $price, bool $active, PlatformUser $actor): array
    {
        $current = collect($this->all())->firstWhere('plan_code', $planCode) ?? throw ApiException::notFound('Ese plan no existe.');
        $amount = Decimal::money($price);

        if (! $amount->isPositive()) {
            throw ApiException::unprocessable('AI-PACK-PRICE', 'El precio debe ser mayor que cero.', ['field' => 'price']);
        }

        $before = $current['requests'].' pedidos · S/ '.$current['price'].($current['active'] ? ' · a la venta' : ' · apagado');
        $after = $requests.' pedidos · S/ '.Decimal::toApi($amount).($active ? ' · a la venta' : ' · apagado');

        if ($before === $after) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($planCode, $requests, $amount, $active, $actor, $before, $after, $current): void {
            $stored = PlatformSettings::read(self::KEY);
            $stored[$planCode] = ['requests' => $requests, 'price' => Decimal::toApi($amount), 'active' => $active, 'updated_at' => now()->toIso8601String()];
            PlatformSettings::write(self::KEY, $stored, (string) $actor->getKey());
            $action = $current['active'] !== $active && $current['requests'] === $requests && $current['price'] === Decimal::toApi($amount) ? ($active ? 'activar' : 'desactivar') : 'editar';
            app(PlatformSession::class)->log(self::ENTITY, $planCode, $action, $before, $after, $actor);
        });

        return collect($this->all())->firstWhere('plan_code', $planCode);
    }

    public function offer(): ?array
    {
        $plan = $this->tenantPlan();

        if ($plan === null) {
            return null;
        }

        $pack = collect($this->all())->firstWhere('plan_code', $plan->code);

        return $pack !== null && $pack['active'] ? $pack : null;
    }

    public function extraThisMonth(): int
    {
        $start = Carbon::now($this->context->timezone())->startOfMonth()->utc();
        $items = DB::connection('pgsql_platform')->table('subscription_items as i')->join('subscriptions as s', 's.id', '=', 'i.subscription_id')
            ->where('s.tenant_id', $this->context->idOrFail())->where('i.addon_code', self::ADDON)->pluck('i.meta');
        $extra = 0;

        foreach ($items as $meta) {
            foreach ((array) (json_decode((string) $meta, true)['purchases'] ?? []) as $purchase) {
                if (isset($purchase['at'], $purchase['requests']) && Carbon::parse((string) $purchase['at'])->greaterThanOrEqualTo($start)) {
                    $extra += (int) $purchase['requests'];
                }
            }
        }

        return $extra;
    }

    public function exhaustedMessage(int $limit): string
    {
        $offer = $this->offer();
        $base = 'La agencia ya usó los '.$limit.' pedidos de IA del mes. El cupo se renueva el 1 del mes siguiente';

        return $offer === null ? $base.'.' : $base.' o con un paquete de '.$offer['requests'].' pedidos extra por S/ '.$offer['price'].' + IGV, que compra quien administra la suscripción desde el asistente.';
    }

    public function exhausted(int $limit): ApiException
    {
        $offer = $this->offer();

        return new ApiException(429, 'AI_QUOTA_EXCEEDED', 'AI_QUOTA_EXCEEDED', $this->exhaustedMessage($limit), [], $offer === null ? [] : ['offer' => $offer]);
    }

    public function purchase(User $actor, AddonPurchases $purchases, AuditLogger $audit): array
    {
        $offer = $this->offer() ?? throw ApiException::unprocessable('AI_PACK_INACTIVE', 'Tu plan no tiene a la venta un paquete extra de pedidos del asistente.');
        $description = 'Paquete de '.$offer['requests'].' pedidos del asistente de IA · pago único';
        $billing = $purchases->once(self::ADDON, $description, BigDecimal::of($offer['price']), ['requests' => $offer['requests'], 'plan' => $offer['plan_code']]);
        $audit->log(self::ENTITY, $offer['plan_code'], 'comprar', null, $offer['requests'].' pedidos · S/ '.$offer['price'].($billing['invoice'] ? ' · factura '.$billing['invoice'] : ''));

        return ['pack' => $offer, 'billing' => $billing, 'extra_this_month' => $this->extraThisMonth()];
    }

    private function tenantPlan(): ?object
    {
        return DB::connection('pgsql_platform')->table('tenants as t')->join('plans as p', 'p.id', '=', 't.plan_id')->where('t.id', $this->context->idOrFail())->first(['p.id', 'p.code']);
    }

    private function monthlyQuota(string $planId): ?int
    {
        $value = DB::connection('pgsql_platform')->table('plan_limits')->where('plan_id', $planId)->where('metric', AssistantWorkflow::QUOTA_METRIC)->value('value');

        return $value === null ? null : (int) $value;
    }
}
