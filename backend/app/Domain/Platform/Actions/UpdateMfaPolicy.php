<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Iam\Support\MfaPolicy;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateMfaPolicy
{
    public function __construct(private readonly MfaPolicy $policy, private readonly PlatformSession $session) {}

    public function update(bool $off, string $mode, array $roles, PlatformUser $actor, ?bool $console = null): array
    {
        $before = $this->policy->platform();
        $console ??= $before['console'];
        $roles = $off ? $before['roles'] : MfaPolicy::onlyKnown($roles, MfaPolicy::baseRoleCodes());
        $names = array_column(MfaPolicy::baseRoles(), 'name', 'code');
        $label = fn (array $codes): string => $codes === [] ? 'ninguno' : implode(', ', array_map(fn (string $code): string => $names[$code] ?? $code, $codes));

        $changes = array_filter([
            'Código de verificación en agencias' => $before['off'] !== $off ? [$before['off'] ? 'no se pide a nadie' : 'se pide', $off ? 'no se pide a nadie' : 'se pide'] : null,
            'Quién decide los roles del código' => $before['mode'] !== $mode ? [MfaPolicy::MODES[$before['mode']], MfaPolicy::MODES[$mode]] : null,
            'Código para el equipo de la consola' => $before['console'] !== $console ? [$before['console'] ? 'se pide' : 'solo el Super Admin', $console ? 'se pide' : 'solo el Super Admin'] : null,
            'Roles que piden código' => $before['roles'] !== $roles ? [$label($before['roles']), $label($roles)] : null,
        ]);

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($off, $mode, $roles, $console, $actor, $changes): void {
            PlatformSettings::write(MfaPolicy::PLATFORM_KEY, ['off' => $off, 'mode' => $mode, 'roles' => $roles, 'console' => $console], (string) $actor->getKey());
            foreach ($changes as $field => [$old, $new]) {
                $this->session->log(UpdatePlatformSettings::ENTITY, $field, 'actualizar', $old, $new, $actor);
            }
        });

        return $this->policy->platformSummary();
    }
}
