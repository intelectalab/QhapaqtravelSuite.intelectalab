<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class LeadSettings
{
    public const SECTION = 'crm_leads';

    public const CAPTURE = ['minimo' => 'Nombre y un medio de contacto', 'completo' => 'También canal, fuente e interés'];

    public const MIN_MINUTES = 5;

    public const MAX_MINUTES = 2880;

    public const DEFAULTS = [
        'capture_mode' => 'minimo',
        'sla_enabled' => true,
        'dispatch_minutes' => 60,
        'response_minutes' => 120,
        'escalate' => true,
        'channel_minutes' => [],
        'intent_weights' => LeadIntent::WEIGHTS,
    ];

    public const LABELS = [
        'capture_mode' => 'Datos obligatorios al registrar una consulta',
        'sla_enabled' => 'Avisos de primera respuesta',
        'dispatch_minutes' => 'Plazo para despachar (minutos)',
        'response_minutes' => 'Plazo para el primer contacto (minutos)',
        'escalate' => 'Avisar al jefe al doble del plazo',
        'channel_minutes' => 'Plazos por canal',
        'intent_weights' => 'Pesos del puntaje de intención',
    ];

    private ?array $cache = null;

    public function __construct(private readonly TenantSettings $settings, private readonly AuditLogger $audit, private readonly CrmCatalog $catalog) {}

    public function values(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $stored = array_intersect_key($this->settings->section(self::SECTION), self::DEFAULTS);

        return $this->cache = [...self::DEFAULTS, ...$stored, 'channel_minutes' => self::channelMap($stored['channel_minutes'] ?? []), 'intent_weights' => self::weights($stored['intent_weights'] ?? [])];
    }

    public function intentWeights(): array
    {
        return $this->values()['intent_weights'];
    }

    public function requiresClassification(): bool
    {
        return $this->values()['capture_mode'] === 'completo';
    }

    public function alertsEnabled(): bool
    {
        return (bool) $this->values()['sla_enabled'];
    }

    public function escalates(): bool
    {
        return (bool) $this->values()['escalate'];
    }

    public function dispatchMinutes(?string $channel): int
    {
        return $this->minutes('dispatch_minutes', $channel);
    }

    public function responseMinutes(?string $channel): int
    {
        return $this->minutes('response_minutes', $channel);
    }

    public function overview(User $viewer): array
    {
        $meta = $this->settings->sections([self::SECTION])[self::SECTION];

        return [
            'values' => $this->values(),
            'defaults' => self::DEFAULTS,
            'options' => [
                'capture_mode' => collect(self::CAPTURE)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                'channels' => $this->channels(),
                'intent_signals' => collect(LeadIntent::SIGNALS)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
            ],
            'limits' => ['min' => self::MIN_MINUTES, 'max' => self::MAX_MINUTES, 'max_weight' => LeadIntent::MAX_WEIGHT],
            'lock_version' => $meta['lock_version'],
            'updated_at' => $meta['updated_at'],
            'updated_by' => $meta['updated_by'],
            'can' => ['manage' => $viewer->can('crm.records.reassign')],
        ];
    }

    public function save(array $data, ?int $lockVersion, User $actor): array
    {
        if (array_key_exists('channel_minutes', $data)) {
            $known = array_column($this->channels(), 'code');
            $unknown = array_diff(array_keys((array) $data['channel_minutes']), $known);

            if ($unknown !== []) {
                throw ApiException::unprocessable('CRM-BR-01', 'Elige los canales de la lista.');
            }

            $data['channel_minutes'] = self::channelMap((array) $data['channel_minutes']);
        }

        if (array_key_exists('intent_weights', $data)) {
            if (array_diff(array_keys((array) $data['intent_weights']), array_keys(LeadIntent::WEIGHTS)) !== []) {
                throw ApiException::unprocessable('CRM-BR-01', 'Elige las señales del puntaje de la lista.');
            }

            $data['intent_weights'] = self::weights([...$this->intentWeights(), ...(array) $data['intent_weights']]);
        }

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

    private function minutes(string $key, ?string $channel): int
    {
        $values = $this->values();
        $minutes = $channel !== null && isset($values['channel_minutes'][$channel]) ? $values['channel_minutes'][$channel] : $values[$key];

        return is_numeric($minutes) ? max(self::MIN_MINUTES, min(self::MAX_MINUTES, (int) $minutes)) : self::DEFAULTS[$key];
    }

    private function channels(): array
    {
        return $this->catalog->options()->get('lead_channel', collect())
            ->reject(fn (array $item): bool => $item['code'] === CrmCatalog::UNCLASSIFIED)
            ->map(fn (array $item): array => ['code' => $item['code'], 'label' => $item['label']])->values()->all();
    }

    private static function weights(mixed $map): array
    {
        $given = is_array($map) ? $map : [];

        return collect(LeadIntent::WEIGHTS)->map(fn (int $default, string $key): int => is_numeric($given[$key] ?? null) ? max(0, min(LeadIntent::MAX_WEIGHT, (int) $given[$key])) : $default)->all();
    }

    private static function channelMap(mixed $map): array
    {
        return collect(is_array($map) ? $map : [])->filter(fn (mixed $minutes): bool => is_numeric($minutes))
            ->map(fn (mixed $minutes): int => max(self::MIN_MINUTES, min(self::MAX_MINUTES, (int) $minutes)))->sortKeys()->all();
    }

    private function text(string $key, mixed $value): ?string
    {
        if ($key === 'capture_mode') {
            return self::CAPTURE[$value] ?? TenantSettings::text($value);
        }

        if ($key === 'channel_minutes') {
            $labels = collect($this->channels())->pluck('label', 'code');

            return collect((array) $value)->map(fn (mixed $minutes, string $code): string => ($labels[$code] ?? $code).' '.$minutes.' min')->implode(', ') ?: 'Sin plazos por canal';
        }

        if ($key === 'intent_weights') {
            return collect((array) $value)->map(fn (mixed $weight, string $signal): string => (LeadIntent::SIGNALS[$signal] ?? $signal).' '.$weight)->implode(', ');
        }

        return TenantSettings::text($value);
    }
}
