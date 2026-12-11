<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\TenantBootstrap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MfaPolicy
{
    public const PLATFORM_KEY = 'mfa_policy';

    public const SECTION = 'security';

    public const MODES = [
        'obligatoria' => 'La consola decide los roles',
        'agencia' => 'Cada agencia decide',
    ];

    public const STAFF_SCOPES = ['tenant', 'mobile'];

    public function platform(): array
    {
        $raw = PlatformSettings::read(self::PLATFORM_KEY);
        $mode = array_key_exists((string) ($raw['mode'] ?? ''), self::MODES) ? (string) $raw['mode'] : 'obligatoria';
        $roles = is_array($raw['roles'] ?? null) ? self::onlyKnown($raw['roles'], self::baseRoleCodes()) : (array) config('access.mfa_roles', []);

        return ['off' => (bool) ($raw['off'] ?? false), 'mode' => $mode, 'roles' => $roles, 'console' => (bool) ($raw['console'] ?? true)];
    }

    public function agency(): ?array
    {
        $values = DB::table('sys_settings')->where('section', self::SECTION)->value('values');
        $values = is_string($values) ? (array) json_decode($values, true) : [];

        if (! is_array($values['mfa_roles'] ?? null)) {
            return null;
        }

        return ['off' => (bool) ($values['mfa_off'] ?? false), 'roles' => array_values(array_map('strval', $values['mfa_roles']))];
    }

    public function effective(): array
    {
        $platform = $this->platform();

        if ($platform['off']) {
            return ['off' => true, 'roles' => [], 'source' => 'consola'];
        }

        if ($platform['mode'] === 'agencia' && ($agency = $this->agency()) !== null) {
            return ['off' => $agency['off'], 'roles' => $agency['off'] ? [] : $agency['roles'], 'source' => 'agencia'];
        }

        return ['off' => false, 'roles' => $platform['roles'], 'source' => 'consola'];
    }

    public function mandatoryFor(User $user): bool
    {
        $policy = $this->effective();

        return ! $policy['off'] && ((bool) $user->mfa_required || in_array((string) $user->getRoleNames()->first(), $policy['roles'], true));
    }

    public function asksFor(User $user): bool
    {
        $policy = $this->effective();

        return ! $policy['off'] && ((bool) $user->mfa_required || (bool) $user->mfa_enabled || in_array((string) $user->getRoleNames()->first(), $policy['roles'], true));
    }

    public function isOff(): bool
    {
        return $this->effective()['off'];
    }

    public function platformSummary(): array
    {
        $platform = $this->platform();

        return [
            ...$platform,
            'roles' => array_map(fn (array $role): array => [...$role, 'required' => in_array($role['code'], $platform['roles'], true)], self::baseRoles()),
            'updated_at' => DB::connection('pgsql_platform')->table('platform_settings')->where('key', self::PLATFORM_KEY)->value('updated_at'),
        ];
    }

    public function agencyOverview(): array
    {
        $platform = $this->platform();
        $agency = $this->agency();
        $effective = $this->effective();
        $row = DB::table('sys_settings as s')->leftJoin('iam_users as u', 'u.id', '=', 's.updated_by')->where('s.section', self::SECTION)->first(['s.updated_at', 's.lock_version', 'u.name as user_name']);
        $users = DB::table('model_has_roles as m')->join('iam_users as u', 'u.id', '=', 'm.model_id')->whereNull('u.deleted_at')->where('u.status', '<>', 'inactivo')->selectRaw('m.role_id, count(*) as total')->groupBy('m.role_id')->pluck('total', 'role_id');
        $base = self::baseRoleCodes();

        return [
            'editable' => ! $platform['off'] && $platform['mode'] === 'agencia',
            'platform' => ['off' => $platform['off'], 'mode' => $platform['mode']],
            'configured' => $agency !== null,
            'off' => $effective['off'],
            'defaults' => $platform['roles'],
            'roles' => DB::table('roles')->whereIn('scope', self::STAFF_SCOPES)->where('name', '<>', 'super_admin')->orderBy('display_name')->get(['id', 'name as code', 'display_name as name', 'scope'])->map(fn (object $role): array => [
                'code' => $role->code,
                'name' => $role->name,
                'custom' => ! in_array($role->code, $base, true),
                'mobile' => $role->scope === 'mobile',
                'users' => (int) ($users[$role->id] ?? 0),
                'required' => in_array($role->code, $effective['roles'], true),
            ])->values()->all(),
            'updated_at' => $row->updated_at ?? null,
            'updated_by' => $row->user_name ?? null,
            'lock_version' => (int) ($row->lock_version ?? 0),
        ];
    }

    public function staffRoles(): Collection
    {
        return DB::table('roles')->whereIn('scope', self::STAFF_SCOPES)->where('name', '<>', 'super_admin')->orderBy('display_name')->get(['id', 'name as code', 'display_name as name', 'scope']);
    }

    public static function baseRoles(): array
    {
        return collect(TenantBootstrap::tenantRoles())
            ->filter(fn (array $seed): bool => in_array($seed['scope'], self::STAFF_SCOPES, true))
            ->map(fn (array $seed): array => ['code' => (string) $seed['id'], 'name' => TenantBootstrap::ROLE_NAMES[$seed['id']] ?? (string) $seed['name'], 'mobile' => $seed['scope'] === 'mobile'])
            ->values()->all();
    }

    public static function baseRoleCodes(): array
    {
        return array_column(self::baseRoles(), 'code');
    }

    public static function onlyKnown(array $roles, array $known): array
    {
        return array_values(array_filter($known, fn (string $code): bool => in_array($code, array_map('strval', $roles), true)));
    }
}
