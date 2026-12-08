<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use RuntimeException;
use Throwable;

final class BackupStoreException extends RuntimeException
{
    public static function from(Throwable $error, string $action): self
    {
        $detail = $error->getPrevious()?->getMessage() ?: $error->getMessage();
        $lower = mb_strtolower($detail);

        $reason = match (true) {
            str_contains($lower, 'authenticat') || str_contains($lower, 'access denied') || str_contains($lower, 'signature') || str_contains($lower, 'invalidaccesskey') => 'el destino rechazó el usuario o la clave',
            str_contains($lower, 'connection refused') || str_contains($lower, 'could not connect') || str_contains($lower, 'unable to connect') || str_contains($lower, 'timed out') || str_contains($lower, 'could not resolve') => 'no se pudo conectar con el servidor del destino',
            str_contains($lower, 'nosuchbucket') || str_contains($lower, 'no such file') || str_contains($lower, 'does not exist') => 'la carpeta o el bucket no existe',
            str_contains($lower, 'permission denied') => 'el usuario no tiene permiso para escribir en esa carpeta',
            default => mb_substr($detail, 0, 200),
        };

        return new self("No pude {$action} en el destino externo: {$reason}.", 0, $error);
    }
}
