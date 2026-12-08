<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Backups\PlatformBackupDirectory;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Errors\ApiException;
use App\Jobs\RunDailyBackup;

final class RequestPlatformBackup
{
    public function __construct(
        private readonly PlatformBackupDirectory $directory,
        private readonly PlatformSession $session,
    ) {}

    public function handle(PlatformUser $actor): void
    {
        if ($this->directory->inProgress('diaria')) {
            throw ApiException::conflict('BACKUP_IN_PROGRESS', 'Ya hay una copia de la plataforma en curso. Espera a que termine.');
        }

        $this->session->log(ManageBackupDestination::ENTITY, 'Copia diaria', 'respaldar_ahora', null, 'en cola', $actor);
        RunDailyBackup::dispatch((string) $actor->getKey());
    }
}
