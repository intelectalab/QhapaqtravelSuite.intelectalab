<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\MfaPolicy;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class SaveMfaRoles
{
    public function __construct(
        private readonly TenantSettings $settings,
        private readonly MfaPolicy $policy,
        private readonly AuditLogger $audit,
    ) {}

    public function save(bool $off, array $roles, User $actor, ?int $expected = null): array
    {
        $platform = $this->policy->platform();

        if ($platform['off'] || $platform['mode'] !== 'agencia') {
            throw ApiException::conflict('CFG-MFA-01', $platform['off'] ? 'La plataforma no pide código de verificación a ninguna agencia por ahora.' : 'Los roles que piden código los define la plataforma para todas las agencias.');
        }

        $staff = $this->policy->staffRoles();
        $names = $staff->pluck('name', 'code')->all();
        $unknown = array_diff($roles, array_keys($names));

        if ($unknown !== []) {
            throw ApiException::unprocessable('CFG-MFA-02', 'Elige roles internos de la agencia.', ['field' => 'roles']);
        }

        $roles = MfaPolicy::onlyKnown($roles, array_keys($names));
        $label = fn (array $codes): string => $codes === [] ? 'ninguno' : implode(', ', array_map(fn (string $code): string => (string) ($names[$code] ?? $code), $codes));

        return DB::transaction(function () use ($off, $roles, $actor, $expected, $label): array {
            $row = DB::table('sys_settings')->where('section', MfaPolicy::SECTION)->lockForUpdate()->first(['lock_version']);

            if ($expected !== null && $row !== null) {
                IfMatch::assertMatches($expected, (int) $row->lock_version, 'La verificación en dos pasos');
            }

            $before = $this->policy->effective();
            $changes = array_filter([
                'security.mfa_off' => $before['off'] !== $off ? [$before['off'] ? 'no se pide a nadie' : 'se pide', $off ? 'no se pide a nadie' : 'se pide'] : null,
                'security.mfa_roles' => ! $off && $before['roles'] !== $roles ? [$label($before['roles']), $label($roles)] : null,
            ]);

            if ($changes === [] && $this->policy->agency() !== null) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
            }

            $current = $this->settings->section(MfaPolicy::SECTION);
            $this->settings->save(MfaPolicy::SECTION, [...$current, 'mfa_off' => $off, 'mfa_roles' => $off ? ($current['mfa_roles'] ?? $before['roles']) : $roles], $actor);

            foreach ($changes as $field => [$old, $new]) {
                $this->audit->log('Configuración', $field, 'actualizar', $old, $new);
            }

            return $this->policy->agencyOverview();
        });
    }
}
