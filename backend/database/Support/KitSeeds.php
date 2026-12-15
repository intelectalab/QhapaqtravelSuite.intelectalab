<?php

declare(strict_types=1);

namespace Database\Support;

use RuntimeException;

final class KitSeeds
{
    private const SHARED = ['permissionGroups', 'productTypes', 'categories', 'tenants', 'roles', 'rolePerms', 'plans', 'settings', 'claimBook', 'ownReviewSettings', 'treasurySettings', 'salesTargetPolicy', 'stages'];

    private const MERGED = ['destinations'];

    private static ?string $pack = null;

    public static function read(string $name): array
    {
        if (self::$pack !== null) {
            return self::fromPack($name);
        }

        return self::kit($name);
    }

    public static function hasPack(string $tenantCode): bool
    {
        $only = array_filter(explode(',', (string) config('demo.packs')));

        return is_dir(self::packDirectory($tenantCode)) && ($only === [] || in_array($tenantCode, $only, true));
    }

    public static function within(string $tenantCode, callable $callback): mixed
    {
        $previous = self::$pack;
        self::$pack = $tenantCode;

        try {
            return $callback();
        } finally {
            self::$pack = $previous;
        }
    }

    private static function fromPack(string $name): array
    {
        $path = self::packDirectory((string) self::$pack)."/{$name}.json";

        if (! is_file($path)) {
            return in_array($name, [...self::SHARED, ...self::MERGED], true) ? self::kit($name) : [];
        }

        return in_array($name, self::MERGED, true) ? [...self::kit($name), ...self::decode($path)] : self::decode($path);
    }

    private static function kit(string $name): array
    {
        $path = base_path("../docs/kit/seeds/{$name}.json");

        if (! is_file($path)) {
            throw new RuntimeException("No se encontró docs/kit/seeds/{$name}.json.");
        }

        return self::decode($path);
    }

    private static function packDirectory(string $tenantCode): string
    {
        return database_path("seeders/Agencias/{$tenantCode}");
    }

    private static function decode(string $path): array
    {
        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
