<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AutomationSettings
{
    public const SECTION = 'mkt_automations';

    public const DEFAULTS = ['quiet_hours' => true, 'send_from' => '08:00', 'send_until' => '21:00'];

    public const LABELS = [
        'quiet_hours' => 'Ventana horaria de envío',
        'send_from' => 'Enviar desde',
        'send_until' => 'Enviar hasta',
    ];

    private ?array $cache = null;

    public function __construct(private readonly TenantSettings $settings, private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function values(): array
    {
        return $this->cache ??= [...self::DEFAULTS, ...array_intersect_key($this->settings->section(self::SECTION), self::DEFAULTS)];
    }

    public function allows(?Carbon $at = null): bool
    {
        $values = $this->values();

        if (! $values['quiet_hours']) {
            return true;
        }

        $time = ($at ?? Carbon::now())->copy()->setTimezone($this->context->timezone())->format('H:i');

        return $values['send_from'] <= $values['send_until']
            ? $time >= $values['send_from'] && $time < $values['send_until']
            : $time >= $values['send_from'] || $time < $values['send_until'];
    }

    public function nextOpening(?Carbon $at = null): Carbon
    {
        $local = ($at ?? Carbon::now())->copy()->setTimezone($this->context->timezone());
        [$hour, $minute] = array_map('intval', explode(':', (string) $this->values()['send_from']));
        $opening = $local->copy()->setTime($hour, $minute);

        return $opening->lessThanOrEqualTo($local) ? $opening->addDay() : $opening;
    }

    public function window(): array
    {
        $values = $this->values();

        return [
            'enabled' => (bool) $values['quiet_hours'],
            'from' => $values['send_from'],
            'until' => $values['send_until'],
            'open_now' => $this->allows(),
            'next_opening' => $this->allows() ? null : $this->nextOpening()->toIso8601String(),
            'lock_version' => $this->settings->sections([self::SECTION])[self::SECTION]['lock_version'],
        ];
    }

    public function overview(User $viewer): array
    {
        $meta = $this->settings->sections([self::SECTION])[self::SECTION];

        return [
            'values' => $this->values(),
            'defaults' => self::DEFAULTS,
            'window' => $this->window(),
            'timezone' => $this->context->timezone(),
            'lock_version' => $meta['lock_version'],
            'updated_at' => $meta['updated_at'],
            'updated_by' => $meta['updated_by'],
            'can' => ['manage' => $viewer->can('marketing.campaigns.manage')],
        ];
    }

    public function save(array $data, ?int $lockVersion, User $actor): array
    {
        return DB::transaction(function () use ($data, $lockVersion, $actor): array {
            $stored = DB::table('sys_settings')->where('section', self::SECTION)->lockForUpdate()->value('lock_version');
            $current = (int) ($stored ?? 0);

            if ($lockVersion !== null && $lockVersion !== $current) {
                throw ApiException::conflict('VERSION_CONFLICT', 'Alguien cambió estos ajustes mientras los editabas. Recarga para ver la última versión.');
            }

            $before = $this->values();
            $after = [...$before, ...array_intersect_key($data, self::DEFAULTS)];

            if ($after['send_from'] === $after['send_until']) {
                throw ApiException::unprocessable('MKT-AUT-WINDOW', 'La hora de inicio y la de fin no pueden ser iguales.');
            }

            $changed = TenantSettings::changes($before, $after);

            if ($changed === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios para guardar.');
            }

            $this->settings->save(self::SECTION, $after, $actor);

            if ($stored === null) {
                DB::table('sys_settings')->where('section', self::SECTION)->update(['lock_version' => 1]);
            }

            foreach ($changed as $key => [$old, $new]) {
                $this->audit->log('Configuración', self::SECTION.'.'.$key, 'actualizar', TenantSettings::text($old), TenantSettings::text($new));
            }

            $this->cache = null;

            return array_keys($changed);
        });
    }
}
