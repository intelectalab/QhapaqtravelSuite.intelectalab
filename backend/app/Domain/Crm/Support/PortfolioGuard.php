<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;

final class PortfolioGuard
{
    public static function owner(User $user, mixed $ownerId, string $entity): bool
    {
        if (Portfolio::ownOnly($user) && (string) $ownerId !== (string) $user->getKey()) {
            throw self::denied($entity);
        }

        return true;
    }

    public static function client(User $user, mixed $clientId, string $entity): bool
    {
        if (Portfolio::ownOnly($user) && ($clientId === null || ! Portfolio::inClients($user, (string) $clientId))) {
            throw self::denied($entity);
        }

        return true;
    }

    private static function denied(string $entity): ApiException
    {
        return ApiException::forbidden('SEC-BR-09', "{$entity} pertenece a la cartera de otro asesor. Si necesitas trabajarlo, pide a tu gerente que te lo reasigne.", ['crm.records.reassign']);
    }
}
