<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\LockoutPolicy;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class SaveAgencyLockout
{
    public function __construct(
        private readonly TenantSettings $settings,
        private readonly LockoutPolicy $policy,
        private readonly AuditLogger $audit,
    ) {}

    public function save(?int $attempts, ?int $minutes, User $actor): array
    {
        $platform = $this->policy->platform();

        if ($attempts !== null && ($attempts < LockoutPolicy::ATTEMPTS[0] || $attempts > $platform['attempts'])) {
            throw ApiException::unprocessable('CFG-LOCK-01', 'Los intentos van de '.LockoutPolicy::ATTEMPTS[0].' a '.$platform['attempts'].': la agencia puede pedir menos intentos que la plataforma, no más.', ['field' => 'attempts']);
        }

        if ($minutes !== null && ($minutes < $platform['minutes'] || $minutes > LockoutPolicy::MINUTES[1])) {
            throw ApiException::unprocessable('CFG-LOCK-02', 'El bloqueo dura de '.$platform['minutes'].' a '.LockoutPolicy::MINUTES[1].' minutos: la agencia puede bloquear por más tiempo que la plataforma, no por menos.', ['field' => 'minutes']);
        }

        return DB::transaction(function () use ($attempts, $minutes, $actor, $platform): array {
            $current = $this->settings->section(LockoutPolicy::SECTION);
            $before = ['attempts' => $current['lockout_attempts'] ?? null, 'minutes' => $current['lockout_minutes'] ?? null];
            $label = fn (?int $value, int $fallback, string $unit): string => $value === null ? "igual que la plataforma ({$fallback} {$unit})" : "{$value} {$unit}";
            $changes = array_filter([
                'security.lockout_attempts' => $before['attempts'] !== $attempts ? [$label($before['attempts'], $platform['attempts'], 'intentos'), $label($attempts, $platform['attempts'], 'intentos')] : null,
                'security.lockout_minutes' => $before['minutes'] !== $minutes ? [$label($before['minutes'], $platform['minutes'], 'min'), $label($minutes, $platform['minutes'], 'min')] : null,
            ]);

            if ($changes === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
            }

            unset($current['lockout_attempts'], $current['lockout_minutes']);
            $this->settings->save(LockoutPolicy::SECTION, [...$current, ...array_filter(['lockout_attempts' => $attempts, 'lockout_minutes' => $minutes], fn (?int $value): bool => $value !== null)], $actor);

            foreach ($changes as $field => [$old, $new]) {
                $this->audit->log('Configuración', $field, 'actualizar', $old, $new);
            }

            return $this->policy->agencyOverview();
        });
    }
}
