<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Iam\Models\AccessToken;
use App\Domain\Iam\Models\User;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

final class SupportAccess
{
    public const ABILITY = 'support:session';

    public const MINUTES = 120;

    private const TOKEN_PREFIX = 'soporte:';

    public static function tokenName(string $operatorId): string
    {
        return self::TOKEN_PREFIX.$operatorId;
    }

    public static function token(?Authenticatable $user): ?AccessToken
    {
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof AccessToken && in_array(self::ABILITY, (array) $token->abilities, true) ? $token : null;
    }

    public static function operatorId(AccessToken $token): string
    {
        return Str::after((string) $token->name, self::TOKEN_PREFIX);
    }

    public static function label(AccessToken|PlatformUser $operator): string
    {
        $name = $operator instanceof PlatformUser ? $operator->name : $operator->device_name;

        return 'Soporte ('.Str::limit((string) $name, 48, '…').')';
    }
}
