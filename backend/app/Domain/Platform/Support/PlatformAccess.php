<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Platform\Models\PlatformUser;

final class PlatformAccess
{
    public static function for(PlatformUser $user): array
    {
        $routes = collect((array) config('access.platform_routes'));
        $granted = $user->platformPermissions();

        return [
            'screens' => $routes->map(fn (array $required): bool => array_intersect($required, $granted) !== []),
            'required' => $routes,
        ];
    }

    public static function roles(): array
    {
        return collect((array) config('access.platform_roles'))->map(fn (array $role, string $code): array => ['code' => $code, 'label' => $role['label'], 'permissions' => $role['permissions']])->values()->all();
    }
}
