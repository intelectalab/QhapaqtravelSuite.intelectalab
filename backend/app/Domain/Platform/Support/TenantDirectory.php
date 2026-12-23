<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Admin\Support\ApiQuota;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TenantDirectory
{
    private const CONNECTION = 'pgsql_platform';

    public function all(): Collection
    {
        $tenants = Tenant::on(self::CONNECTION)->orderBy('code')->get();

        return $tenants->map(fn (Tenant $tenant) => $this->summary($tenant, $this->counts()));
    }

    public function locate(string $id): ?Tenant
    {
        return Tenant::on(self::CONNECTION)->where(Str::isUuid($id) ? 'id' : 'code', $id)->first();
    }

    public function find(string $id): ?array
    {
        $tenant = $this->locate($id);

        if ($tenant === null) {
            return null;
        }

        $sedes = DB::connection(self::CONNECTION)->table('iam_sedes')->where('tenant_id', $tenant->getKey())->whereNull('deleted_at')
            ->orderByDesc('is_main')->orderBy('name')->get(['code', 'name', 'city', 'status', 'is_main']);

        $admins = DB::connection(self::CONNECTION)->table('iam_users as u')
            ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('u.tenant_id', $tenant->getKey())->where('r.name', 'tenant_admin')->whereNull('u.deleted_at')
            ->orderBy('u.name')->get(['u.code', 'u.name', 'u.email', 'u.status', 'u.last_login_at']);

        $summary = $this->summary($tenant, $this->counts());

        return [
            ...$summary,
            'usage' => $this->usage($tenant, $summary),
            'entitlements' => collect(app(Entitlements::class)->for((string) $tenant->getKey()))->filter(fn (array $feature): bool => $feature['enabled'])
                ->map(fn (array $feature, string $key): array => ['key' => $key, 'label' => $feature['label'], 'source' => $feature['source'], 'valid_until' => $feature['valid_until']])->sortBy('label')->values()->all(),
            'fiscal_address' => $tenant->fiscal_address,
            'business_type' => $tenant->business_type,
            'timezone' => $tenant->timezone,
            'base_currency' => $tenant->base_currency,
            'alt_currency' => $tenant->alt_currency,
            'country' => $tenant->country,
            'locale' => $tenant->locale,
            'locations' => $sedes,
            'admins' => $admins,
            'history' => $this->history($tenant),
            'subscription' => $this->subscription($tenant),
            'backup' => $this->backup($tenant),
        ];
    }

    private function backup(Tenant $tenant): array
    {
        $rows = DB::connection(self::CONNECTION)->table('tenant_backups')->where('tenant_id', $tenant->getKey())->where('trigger', '<>', 'extraccion')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(['code', 'trigger', 'status', 'size_bytes', 'finished_at', 'created_at']);
        $shape = fn (?object $row): ?array => $row === null ? null : [
            'code' => $row->code,
            'trigger' => $row->trigger,
            'status' => $row->status,
            'size_bytes' => $row->size_bytes === null ? null : (int) $row->size_bytes,
            'finished_at' => $row->finished_at,
            'created_at' => $row->created_at,
        ];

        return ['last' => $shape($rows->first()), 'last_ok' => $shape($rows->first(fn (object $row): bool => in_array($row->status, ['disponible', 'vencido'], true)))];
    }

    private function usage(Tenant $tenant, array $summary): array
    {
        $tenantId = (string) $tenant->getKey();
        $used = [
            'users' => (float) $summary['users'],
            'sedes' => (float) $summary['sedes'],
            'storage_gb' => round(((int) $tenant->storage_used_bytes) / 1024 ** 3, 4),
            'reservations_month' => (float) UsageMeter::used($tenantId, 'reservations_month', true),
            'whatsapp_month' => (float) UsageMeter::used($tenantId, 'whatsapp_month', true),
            'email_month' => (float) UsageMeter::used($tenantId, 'email_month', true),
            'api_calls_month' => (float) app(ApiQuota::class)->used($tenantId),
        ];

        return collect($used)->map(fn (float $value, string $metric): array => [
            'metric' => $metric,
            'used' => $value,
            'limit' => $tenant->plan_id === null ? null : EffectiveLimits::limit($tenantId, (string) $tenant->plan_id, $metric),
        ])->values()->all();
    }

    private function subscription(Tenant $tenant): ?array
    {
        $db = DB::connection(self::CONNECTION);
        $subscription = $db->table('subscriptions')->where('tenant_id', $tenant->getKey())->where('status', '<>', 'canceled')
            ->first(['id', 'code', 'status', 'cycle', 'current_period_start', 'current_period_end', 'trial_ends_at', 'credit_balance', 'lock_version']);

        if ($subscription === null) {
            return null;
        }

        $change = $db->table('subscription_changes as c')->leftJoin('plans as p', 'p.id', '=', 'c.to_plan_id')
            ->where('c.subscription_id', $subscription->id)->where('c.status', 'scheduled')->whereIn('c.kind', ['upgrade', 'downgrade', 'cycle'])
            ->first(['c.kind', 'c.to_cycle', 'c.effective_at', 'p.code as plan_code', 'p.name as plan_name']);

        return [
            'code' => $subscription->code,
            'status' => $subscription->status,
            'cycle' => $subscription->cycle,
            'period_start' => $subscription->current_period_start,
            'period_end' => $subscription->current_period_end,
            'trial_ends_at' => $subscription->trial_ends_at,
            'credit_balance' => (string) $subscription->credit_balance,
            'lock_version' => (int) $subscription->lock_version,
            'scheduled' => $change ? ['kind' => $change->kind, 'plan' => ['code' => $change->plan_code, 'name' => $change->plan_name], 'cycle' => $change->to_cycle, 'effective_at' => $change->effective_at] : null,
        ];
    }

    private function history(Tenant $tenant): Collection
    {
        return DB::connection(self::CONNECTION)->table('audit_events as a')
            ->leftJoin('platform_users as p', 'p.id', '=', 'a.actor_id')
            ->where('a.entity', 'Tenant')->where('a.entity_id', $tenant->code)
            ->orderByDesc('a.occurred_at')->limit(20)
            ->get(['a.action', 'a.before_value', 'a.after_value', 'a.occurred_at', 'p.name as actor']);
    }

    private ?array $counts = null;

    private function counts(): array
    {
        return $this->counts ??= [
            'users' => DB::connection(self::CONNECTION)->table('iam_users')->whereNull('deleted_at')->where('status', 'activo')
                ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id')->all(),
            'sedes' => DB::connection(self::CONNECTION)->table('iam_sedes')->whereNull('deleted_at')
                ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id')->all(),
            'plans' => Plan::on(self::CONNECTION)->get()->keyBy('id'),
            'trialing' => DB::connection(self::CONNECTION)->table('subscriptions')->where('status', 'trialing')->pluck('tenant_id', 'tenant_id')->all(),
            'mrr' => app(BillingMetrics::class)->subscriptions()->whereIn('status', BillingMetrics::BILLABLE)->pluck('mrr', 'tenant_id')->all(),
        ];
    }

    private function summary(Tenant $tenant, array $counts): array
    {
        $plan = $counts['plans'][$tenant->plan_id] ?? null;

        return [
            'id' => $tenant->getKey(),
            'code' => $tenant->code,
            'name' => $tenant->commercial_name,
            'legal_name' => $tenant->legal_name,
            'ruc' => $tenant->ruc,
            'subdomain' => $tenant->subdomain,
            'initials' => $tenant->logo_initials,
            'admin_email' => $tenant->admin_email,
            'status' => $tenant->status,
            'plan' => $plan ? ['code' => $plan->code, 'name' => $plan->name, 'rank' => $plan->rank, 'price_month' => $plan->price_month] : null,
            'users' => (int) ($counts['users'][$tenant->getKey()] ?? 0),
            'sedes' => (int) ($counts['sedes'][$tenant->getKey()] ?? 0),
            'modules' => $tenant->modules,
            'mrr' => number_format((float) ($counts['mrr'][$tenant->getKey()] ?? 0), 2, '.', ''),
            'storage_used_bytes' => $tenant->storage_used_bytes,
            'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
            'trial_ended' => $tenant->status === 'prueba' && ! isset($counts['trialing'][$tenant->getKey()]),
            'suspend_reason' => $tenant->suspend_reason,
            'suspended_at' => $tenant->suspended_at?->toIso8601String(),
            'created_at' => $tenant->created_at?->toIso8601String(),
            'lock_version' => (int) $tenant->lock_version,
        ];
    }
}
