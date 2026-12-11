<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Iam\Support\LockoutPolicy;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\MailSenderName;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateAccessSettings
{
    public function __construct(
        private readonly PlatformSession $session,
        private readonly MailSenderName $sender,
        private readonly LockoutPolicy $lockout,
    ) {}

    public function lockoutOverview(): array
    {
        $raw = PlatformSettings::read(LockoutPolicy::PLATFORM_KEY);
        $current = $this->lockout->platform();

        return [
            'attempts' => $current['attempts'],
            'minutes' => $current['minutes'],
            'notify' => $current['notify'],
            'configured' => $current['configured'],
            'limits' => ['attempts' => LockoutPolicy::ATTEMPTS, 'minutes' => LockoutPolicy::MINUTES],
            'updated_at' => $raw['updated_at'] ?? null,
        ];
    }

    public function saveSender(string $mode, PlatformUser $actor): array
    {
        $before = $this->sender->mode();

        if ($before === $mode) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($mode, $before, $actor): void {
            PlatformSettings::write(MailSenderName::KEY, ['mode' => $mode, 'updated_at' => now()->toIso8601String()], (string) $actor->getKey());
            $this->session->log(UpdatePlatformSettings::ENTITY, 'Nombre del remitente', 'actualizar', MailSenderName::MODES[$before], MailSenderName::MODES[$mode], $actor);
        });

        return $this->sender->overview();
    }

    public function saveLockout(int $attempts, int $minutes, bool $notify, PlatformUser $actor): array
    {
        $before = $this->lockout->platform();
        $changes = array_filter([
            'Intentos antes de bloquear la cuenta' => $before['attempts'] !== $attempts ? [(string) $before['attempts'], (string) $attempts] : null,
            'Minutos de bloqueo' => $before['minutes'] !== $minutes ? [(string) $before['minutes'], (string) $minutes] : null,
            'Aviso por correo al bloquearse' => $before['notify'] !== $notify ? [$before['notify'] ? 'encendido' : 'apagado', $notify ? 'encendido' : 'apagado'] : null,
        ]);

        if ($changes === [] && $before['configured']) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($attempts, $minutes, $notify, $actor, $changes): void {
            PlatformSettings::write(LockoutPolicy::PLATFORM_KEY, ['attempts' => $attempts, 'minutes' => $minutes, 'notify' => $notify, 'updated_at' => now()->toIso8601String()], (string) $actor->getKey());

            foreach ($changes as $field => [$old, $new]) {
                $this->session->log(UpdatePlatformSettings::ENTITY, $field, 'actualizar', $old, $new, $actor);
            }
        });

        return $this->lockoutOverview();
    }
}
