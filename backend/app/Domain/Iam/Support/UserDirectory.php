<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UserDirectory
{
    private const STAFF_SCOPES = ['tenant', 'mobile'];

    public function list(): Collection
    {
        $roles = DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')->get(['m.model_id', 'r.name', 'r.display_name'])->keyBy('model_id');
        $pending = DB::table('iam_user_invitations')->whereNull('accepted_at')->where('expires_at', '>', now())->pluck('expires_at', 'user_id');
        $opportunities = DB::table('crm_opportunities')->whereNull('deleted_at')->whereNotIn('stage', ['ganada', 'perdida'])->whereNotNull('owner_id')->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');
        $activities = DB::table('crm_activities')->whereIn('status', ['pendiente', 'vencida'])->whereNotNull('owner_id')->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');
        $policy = app(MfaPolicy::class)->effective();

        return DB::table('iam_users as u')
            ->leftJoin('iam_sedes as s', 's.id', '=', 'u.sede_id')
            ->whereNull('u.deleted_at')
            ->orderBy('u.name')
            ->get(['u.id', 'u.code', 'u.name', 'u.email', 'u.phone', 'u.status', 'u.mfa_enabled', 'u.mfa_required', 'u.last_login_at', 'u.avatar_color', 'u.deactivated_reason', 'u.created_at', 'u.client_id', 'u.agency_id', 'u.provider_id', 'u.reservation_id', 's.id as sede_id', 's.name as sede_name'])
            ->map(fn (object $user) => [
                'id' => $user->id,
                'code' => $user->code,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status,
                'role' => isset($roles[$user->id]) ? ['code' => $roles[$user->id]->name, 'name' => $roles[$user->id]->display_name] : null,
                'sede' => $user->sede_id ? ['id' => $user->sede_id, 'name' => $user->sede_name] : null,
                'mfa' => ['enabled' => (bool) $user->mfa_enabled, 'required' => ! $policy['off'] && ((bool) $user->mfa_required || in_array($roles[$user->id]->name ?? null, $policy['roles'], true))],
                'last_login_at' => $user->last_login_at,
                'color' => $user->avatar_color,
                'deactivated_reason' => $user->deactivated_reason,
                'invitation_expires_at' => $pending[$user->id] ?? null,
                'channel' => collect(StaffSeats::EXTERNAL_LINKS)->contains(fn (string $column): bool => $user->{$column} !== null),
                'workload' => ['opportunities' => (int) ($opportunities[$user->id] ?? 0), 'activities' => (int) ($activities[$user->id] ?? 0)],
            ]);
    }

    public function find(string $id): array
    {
        $user = User::query()->with(['roles', 'sede'])->whereNull('deleted_at')->where(fn ($query) => Str::isUuid($id) ? $query->whereKey($id) : $query->where('code', $id))->first()
            ?? throw ApiException::notFound('El usuario no existe.');
        $role = $user->primaryRole();
        $pending = DB::table('iam_user_invitations')->where('user_id', $user->getKey())->whereNull('accepted_at')->where('expires_at', '>', now())->max('expires_at');
        $activity = DB::table('audit_events')
            ->where(fn ($query) => $query->where('actor_id', $user->getKey())->orWhere(fn ($own) => $own->where('entity', 'Usuario')->whereIn('entity_id', array_filter([$user->code, $user->email]))))
            ->orderByDesc('occurred_at')
            ->limit(15)
            ->get(['id', 'code', 'entity', 'entity_id', 'action', 'before_value', 'after_value', 'is_critical', 'occurred_at']);
        $permissions = $user->getAllPermissions()->pluck('name')->sort()->values()->all();
        $modules = DB::table('permissions')->whereIn('name', $permissions)->where('guard_name', 'api')->orderBy('module')->orderBy('name')->get(['name', 'module'])->groupBy('module');
        $grouped = [];
        $totals = DB::table('permissions')->where('guard_name', 'api')->selectRaw('module, count(*) as total')->groupBy('module')->pluck('total', 'module');

        foreach ($modules as $module => $items) {
            $grouped[] = ['module' => (string) $module, 'permissions' => $items->pluck('name')->values()->all(), 'total' => (int) ($totals[$module] ?? $items->count())];
        }

        return [
            'id' => $user->getKey(),
            'code' => $user->code,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'sede_id' => $user->sede_id,
            'status' => $user->status,
            'mfa_enabled' => (bool) $user->mfa_enabled,
            'mfa_required' => $user->mfaMandatory(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'last_login_ip' => $user->last_login_ip,
            'avatar_color' => $user->avatar_color,
            'invited_at' => $user->invited_at?->toIso8601String(),
            'deactivated_at' => $user->deactivated_at?->toIso8601String(),
            'deactivated_reason' => $user->deactivated_reason,
            'locale' => $user->locale,
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
            'role' => $role ? ['code' => $role->name, 'name' => $role->display_name, 'scope' => $role->scope] : null,
            'sede' => $user->sede ? ['id' => $user->sede->getKey(), 'name' => $user->sede->name] : null,
            'invitation_expires_at' => $pending,
            'permissions' => $permissions,
            'permission_modules' => $grouped,
            'workload' => [
                'opportunities' => DB::table('crm_opportunities')->where('owner_id', $user->getKey())->whereNull('deleted_at')->whereNotIn('stage', ['ganada', 'perdida'])->count(),
                'activities' => DB::table('crm_activities')->where('owner_id', $user->getKey())->whereIn('status', ['pendiente', 'vencida'])->count(),
                'clients' => DB::table('crm_clients')->where('owner_id', $user->getKey())->whereNull('deleted_at')->count(),
            ],
            'activity' => $activity->map(fn (object $event): array => [
                'id' => $event->id,
                'code' => (string) $event->code,
                'entity' => $event->entity,
                'entity_id' => $event->entity_id,
                'action' => $event->action,
                'before' => $event->before_value,
                'after' => $event->after_value,
                'critical' => (bool) $event->is_critical,
                'at' => $event->occurred_at,
            ])->values()->all(),
        ];
    }

    public function options(): array
    {
        $mfaRoles = app(MfaPolicy::class)->effective()['roles'];

        return [
            'roles' => DB::table('roles')->whereIn('scope', self::STAFF_SCOPES)->where('name', '<>', 'super_admin')->orderBy('display_name')->get(['name as code', 'display_name as name', 'description'])
                ->map(fn (object $role): array => ['code' => $role->code, 'name' => $role->name, 'description' => $role->description, 'mfa' => in_array($role->code, $mfaRoles, true)])->values(),
            'sedes' => DB::table('iam_sedes')->whereNull('deleted_at')->where('status', 'activa')->orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
