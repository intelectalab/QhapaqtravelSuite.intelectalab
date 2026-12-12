<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class MarketingMeasurement
{
    public const SECTION = 'marketing';

    public const TRACKING = ['correo_agencia' => 'Con correo propio', 'siempre' => 'Siempre', 'nunca' => 'Nunca'];

    public const AUTOMATED_OPENS = ['separar' => 'Aparte', 'contar' => 'Contarlas'];

    public const DEFAULTS = [
        'attribution_days' => 30,
        'own_tracking' => 'correo_agencia',
        'automated_opens' => 'separar',
        'soft_bounce_limit' => 3,
        'cart_abandoned_minutes' => 60,
    ];

    public const LABELS = [
        'attribution_days' => 'Ventana de atribución (días)',
        'own_tracking' => 'Seguimiento propio de aperturas y clics',
        'automated_opens' => 'Aperturas automáticas',
        'soft_bounce_limit' => 'Rebotes temporales antes de bloquear',
        'cart_abandoned_minutes' => 'Carrito abandonado tras (minutos)',
    ];

    private ?array $cache = null;

    public function __construct(private readonly TenantSettings $settings, private readonly AuditLogger $audit) {}

    public function values(): array
    {
        return $this->cache ??= [...self::DEFAULTS, ...array_intersect_key($this->settings->section(self::SECTION), self::DEFAULTS)];
    }

    public function attributionDays(): int
    {
        return (int) $this->values()['attribution_days'];
    }

    public function tracks(bool $agencyMailbox): bool
    {
        return match ($this->values()['own_tracking']) {
            'siempre' => true,
            'nunca' => false,
            default => $agencyMailbox,
        };
    }

    public function countsAutomatedOpens(): bool
    {
        return $this->values()['automated_opens'] === 'contar';
    }

    public function softBounceLimit(): int
    {
        return (int) $this->values()['soft_bounce_limit'];
    }

    public function cartAbandonedMinutes(): int
    {
        return (int) $this->values()['cart_abandoned_minutes'];
    }

    public function overview(User $viewer): array
    {
        $meta = $this->settings->sections([self::SECTION])[self::SECTION];

        return [
            'values' => $this->values(),
            'defaults' => self::DEFAULTS,
            'options' => [
                'own_tracking' => collect(self::TRACKING)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                'automated_opens' => collect(self::AUTOMATED_OPENS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'lock_version' => $meta['lock_version'],
            'updated_at' => $meta['updated_at'],
            'updated_by' => $meta['updated_by'],
            'blocks' => app(EmailBlocks::class)->list(),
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
            $changed = TenantSettings::changes($before, $after);

            if ($changed === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios para guardar.');
            }

            $this->settings->save(self::SECTION, $after, $actor);

            if ($stored === null) {
                DB::table('sys_settings')->where('section', self::SECTION)->update(['lock_version' => 1]);
            }

            foreach ($changed as $key => [$old, $new]) {
                $this->audit->log('Configuración', self::SECTION.'.'.$key, 'actualizar', $this->text($key, $old), $this->text($key, $new));
            }

            $this->cache = null;

            return array_keys($changed);
        });
    }

    private function text(string $key, mixed $value): ?string
    {
        return match ($key) {
            'own_tracking' => self::TRACKING[$value] ?? TenantSettings::text($value),
            'automated_opens' => self::AUTOMATED_OPENS[$value] ?? TenantSettings::text($value),
            default => TenantSettings::text($value),
        };
    }
}
