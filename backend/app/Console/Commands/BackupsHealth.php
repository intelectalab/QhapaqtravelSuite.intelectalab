<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Platform\Backups\BackupHealth;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\BackupSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Console\Command;

final class BackupsHealth extends Command
{
    protected $signature = 'backups:health';

    protected $description = 'Revisa el estado de los respaldos y avisa por correo a los Super Admin una vez por incidente';

    public function handle(BackupHealth $health, BackupSettings $settings, QueuedMail $mail): int
    {
        $issues = collect($health->issues())->reject(fn (array $issue): bool => in_array($issue['code'], BackupHealth::SILENT, true))->keyBy('code');
        $open = $settings->alerts();
        $next = [];

        foreach ($issues as $code => $issue) {
            $next[$code] = $open[$code] ?? ['since' => now()->toIso8601String(), 'mailed_at' => null];

            if ($next[$code]['mailed_at'] === null) {
                $this->notify($mail, $issue);
                $next[$code]['mailed_at'] = now()->toIso8601String();
            }
        }

        if ($next !== $open) {
            $settings->storeAlerts($next);
        }

        $this->info($issues->isEmpty() ? 'Respaldos al día.' : $issues->count().' avisos abiertos.');

        return self::SUCCESS;
    }

    private function notify(QueuedMail $mail, array $issue): void
    {
        $body = implode("\n\n", [
            $issue['title'].'.',
            $issue['detail'],
            ProductName::text('Revisa el estado en la consola de {producto}: ').rtrim((string) config('app.frontend_url', config('app.url')), '/').'/plataforma/respaldos',
            'Este correo sale una sola vez por incidente. Si se resuelve y vuelve a pasar, te avisamos de nuevo.',
        ]);

        PlatformUser::query()->where('role', PlatformUser::SUPER_ADMIN)->where('status', 'activo')->orderBy('email')->get(['email', 'name'])
            ->each(fn (PlatformUser $user) => $mail->send((string) $user->email, (string) $user->name, 'Respaldos: '.mb_strtolower($issue['title']), $body));
    }
}
