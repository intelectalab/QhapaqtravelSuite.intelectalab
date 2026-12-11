<?php

declare(strict_types=1);

namespace App\Domain\Reports\Support;

use App\Domain\Iam\Models\User;

final class RecordExports
{
    public const AUDIT = 'auditoria';

    public const CATALOG = 'catalogo_productos';

    public const PERMISSIONS = [
        self::AUDIT => ['admin.audit.view'],
        self::CATALOG => ['catalog.products.view'],
    ];

    public static function keysFor(User $user): array
    {
        return array_keys(array_filter(self::PERMISSIONS, fn (array $permissions): bool => collect($permissions)->contains(fn (string $permission): bool => $user->can($permission))));
    }

    public static function allows(User $user, string $key): bool
    {
        return in_array($key, self::keysFor($user), true);
    }
}
