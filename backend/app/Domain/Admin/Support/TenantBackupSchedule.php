<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;

final class TenantBackupSchedule
{
    public const SECTION = 'backups';

    public const FREQUENCIES = ['off' => 'Desactivada', 'weekly' => 'Semanal', 'monthly' => 'Mensual'];

    public const DEFAULT = ['frequency' => 'off', 'time' => '03:00'];

    public function __construct(private readonly TenantSettings $settings, private readonly AuditLogger $audit) {}

    public function current(): array
    {
        $values = $this->settings->section(self::SECTION);

        return array_filter([
            'frequency' => $values['frequency'] ?? self::DEFAULT['frequency'],
            'weekday' => isset($values['weekday']) ? (int) $values['weekday'] : null,
            'monthday' => isset($values['monthday']) ? (int) $values['monthday'] : null,
            'time' => $values['time'] ?? self::DEFAULT['time'],
        ], fn (mixed $value): bool => $value !== null);
    }

    public function save(array $data, User $actor): array
    {
        $before = $this->current();
        $values = array_filter([
            'frequency' => $data['frequency'],
            'weekday' => $data['frequency'] === 'weekly' ? (int) $data['weekday'] : null,
            'monthday' => $data['frequency'] === 'monthly' ? (int) $data['monthday'] : null,
            'time' => $data['time'] ?? self::DEFAULT['time'],
        ], fn (mixed $value): bool => $value !== null);
        $this->settings->save(self::SECTION, $values, $actor);
        $this->audit->log('Respaldo', 'programacion', 'actualizar', self::describe($before), self::describe($values));

        return $values;
    }

    public function nextRun(CarbonImmutable $now): ?CarbonImmutable
    {
        $schedule = $this->current();

        if ($schedule['frequency'] === 'off') {
            return null;
        }

        [$hour, $minute] = array_map('intval', explode(':', (string) $schedule['time']));
        $candidate = $now->setTime($hour, $minute);

        if ($schedule['frequency'] === 'weekly') {
            $candidate = $candidate->addDays(((int) $schedule['weekday'] - $candidate->dayOfWeekIso + 7) % 7);

            return $candidate->lessThanOrEqualTo($now) ? $candidate->addWeek() : $candidate;
        }

        $candidate = $candidate->setDay(min((int) $schedule['monthday'], $candidate->daysInMonth));

        return $candidate->lessThanOrEqualTo($now) ? $candidate->addMonthNoOverflow()->setDay(min((int) $schedule['monthday'], $candidate->addMonthNoOverflow()->daysInMonth)) : $candidate;
    }

    public function lastDue(CarbonImmutable $now): ?CarbonImmutable
    {
        $next = $this->nextRun($now);

        if ($next === null) {
            return null;
        }

        return $this->current()['frequency'] === 'weekly' ? $next->subWeek() : $next->subMonthNoOverflow();
    }

    public static function describe(array $schedule): string
    {
        $days = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

        return match ($schedule['frequency'] ?? 'off') {
            'weekly' => 'Semanal, los '.($days[(int) ($schedule['weekday'] ?? 1)] ?? 'lunes').' a las '.($schedule['time'] ?? '03:00'),
            'monthly' => 'Mensual, el día '.(int) ($schedule['monthday'] ?? 1).' a las '.($schedule['time'] ?? '03:00'),
            default => 'Desactivada',
        };
    }
}
