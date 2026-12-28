<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Support\IntegrationCatalog;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\Entitlements;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AccessMap
{
    public function for(User $user): array
    {
        $permissions = $user->getAllPermissions()->pluck('name')->flip();
        $experience = RoleExperience::for($user);
        $backoffice = $experience['experience'] === 'backoffice';
        $screens = collect(config('access.routes'))->map(fn (array $required, string $path) => $backoffice ? $this->satisfies($required, $permissions->all()) : $this->isOwnHome($experience, $path));
        $platform = collect((array) config('access.platform_routes'));

        return [
            'experience' => $experience['experience'],
            'home' => $experience['home'],
            'routes' => $screens->filter()->keys()->values(),
            'screens' => $screens->merge($platform->map(fn (): bool => false)),
            'required' => $this->requirements(collect(config('access.routes'))->reject(fn (array $required, string $path): bool => $screens[$path]))->merge($platform),
            'locked' => $this->locked((string) $user->tenant_id),
            'upcoming' => $this->upcoming(),
        ];
    }

    private function upcoming(): array
    {
        return collect((array) config('integrations.screens'))
            ->reject(fn (array $paths, string $feature): bool => IntegrationReadiness::usable($feature))
            ->flatMap(fn (array $paths, string $feature): array => collect($paths)->mapWithKeys(fn (string $path): array => [$path => ['feature' => $feature, 'label' => IntegrationCatalog::PLATFORM[$feature]['label'] ?? $feature, 'message' => IntegrationCatalog::missing($feature)]])->all())
            ->all();
    }

    public function outsideAgency(): array
    {
        $routes = collect(config('access.routes'));

        return ['screens' => $routes->map(fn (): bool => false), 'required' => $this->requirements($routes)];
    }

    private function requirements(Collection $routes): Collection
    {
        return $routes->map(fn (array $required): array => array_values(array_diff($required, ['*'])));
    }

    private function locked(string $tenantId): array
    {
        $features = app(Entitlements::class)->for($tenantId);
        $screens = collect((array) config('entitlements.screens'));
        $locked = $screens
            ->reject(fn (array $paths, string $feature): bool => (bool) ($features[$feature]['enabled'] ?? false))
            ->flatMap(fn (array $paths, string $feature): array => collect($paths)->mapWithKeys(fn (string $path): array => [$path => ['feature' => $feature, 'label' => (string) ($features[$feature]['label'] ?? $feature)]])->all());
        $open = $screens
            ->filter(fn (array $paths, string $feature): bool => (bool) ($features[$feature]['enabled'] ?? false))
            ->flatten()
            ->filter(fn (string $path): bool => $locked->keys()->contains(fn (string $prefix): bool => str_starts_with($path, rtrim($prefix, '/').'/')))
            ->mapWithKeys(fn (string $path): array => [$path => null]);

        return $locked->merge($open)->all();
    }

    public function allows(User $user, string $path): bool
    {
        $routes = config('access.routes');
        $match = $this->match($path);

        $experience = RoleExperience::for($user);

        if ($experience['experience'] !== 'backoffice') {
            return $match !== null && $this->isOwnHome($experience, $match);
        }

        return $match === null || $this->satisfies($routes[$match], $user->getAllPermissions()->pluck('name')->flip()->all());
    }

    private function isOwnHome(array $experience, string $path): bool
    {
        return $experience['experience'] === 'mobile' && $path === $experience['home'];
    }

    public function requiredFor(string $path): array
    {
        $match = $this->match($path);

        return $match === null ? [] : array_values(array_diff(config('access.routes')[$match], ['*']));
    }

    public function screenOf(string $path): ?string
    {
        return $this->match($path);
    }

    public function matrix(): array
    {
        $routes = config('access.routes');
        $experiences = collect(config('access.roles'))->map(fn (array $role) => $role['experience']);
        $homes = collect(config('access.roles'))->map(fn (array $role) => $role['home']);
        $grants = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->get(['rp.role_id', 'p.name'])->groupBy('role_id');
        $roles = DB::table('roles')->where('name', '<>', 'super_admin')->orderByRaw("case scope when 'tenant' then 0 when 'mobile' then 1 else 2 end")->orderBy('is_custom')->orderBy('display_name')->get(['id', 'name', 'display_name', 'scope', 'is_custom', 'experience']);
        $modules = DB::table('permissions')->where('guard_name', 'api')->whereNotIn('name', (array) config('access.platform_permissions'))->get(['name', 'module'])->groupBy('module');
        $users = DB::table('model_has_roles as m')->join('iam_users as u', 'u.id', '=', 'm.model_id')->whereNull('u.deleted_at')->where('u.status', 'activo')->selectRaw('m.role_id, count(*) as total')->groupBy('m.role_id')->pluck('total', 'role_id');

        $rows = $roles->map(function (object $role) use ($routes, $grants, $experiences, $homes, $modules, $users): array {
            $permissions = ($grants[$role->id] ?? collect())->pluck('name')->flip()->all();
            $experience = $experiences[$role->name] ?? $role->experience ?? 'backoffice';
            $screens = collect($routes)->map(fn (array $required) => $experience === 'backoffice' && $this->satisfies($required, $permissions));

            return [
                'role' => $role->name,
                'name' => $role->display_name,
                'scope' => $role->scope,
                'custom' => (bool) $role->is_custom,
                'experience' => $experience,
                'screens' => $screens->all(),
                'allowed' => $screens->filter()->count(),
                'home' => $homes[$role->name] ?? ($experience === 'backoffice' ? '/dashboard' : ($experience === 'mobile' ? '/mobile/operador' : '/portal')),
                'data_scope' => RoleProfiles::dataScope($role->name, $role->scope),
                'modules' => $modules->map(fn ($items, string $module): array => ['module' => $module, 'granted' => $items->filter(fn (object $item): bool => isset($permissions[$item->name]))->count(), 'total' => $items->count()])->filter(fn (array $item): bool => $item['granted'] > 0)->values()->all(),
                'denied' => RoleProfiles::denied($experience, $permissions),
                'external' => RoleProfiles::external($role->name, $experience),
                'users' => (int) ($users[$role->id] ?? 0),
            ];
        })->values();

        return [
            'screens' => collect($routes)->map(fn (array $required, string $path): array => ['path' => $path, 'permissions' => $required])->values()->all(),
            'external' => collect(RoleProfiles::EXTERNAL)->map(fn (array $row): array => ['key' => $row['key'], 'label' => $row['label'], 'path' => $row['path']])->values()->all(),
            'roles' => $rows->all(),
            'summary' => $rows->map(fn (array $row): array => ['role' => $row['role'], 'name' => $row['name'], 'allowed' => $row['allowed'], 'total' => count($routes)])->all(),
        ];
    }

    private function match(string $path): ?string
    {
        return collect(array_keys(config('access.routes')))
            ->filter(fn (string $prefix) => $path === $prefix || str_starts_with($path, "{$prefix}/"))
            ->sortByDesc(fn (string $prefix) => strlen($prefix))
            ->first();
    }

    private function satisfies(array $required, array $permissions): bool
    {
        return in_array('*', $required, true) || collect($required)->contains(fn (string $permission) => isset($permissions[$permission]));
    }
}
