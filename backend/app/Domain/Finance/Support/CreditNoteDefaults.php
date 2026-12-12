<?php

declare(strict_types=1);

namespace App\Domain\Finance\Support;

use App\Domain\Admin\Support\TenantSettings;

final class CreditNoteDefaults
{
    public const SECTION = 'currency';

    public const TOTAL_REASONS = ['01', '06'];

    public const PARTIAL_REASONS = ['09', '07'];

    public const UNACCEPTED = ['pendiente', 'bloquear', 'al_aceptar'];

    public const DEFAULTS = [
        'cancel_note_total_reason' => '01',
        'cancel_note_partial_reason' => '09',
        'cancel_note_unaccepted' => 'pendiente',
    ];

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $stored): array
    {
        return [
            'cancel_note_total_reason' => self::pick($stored['cancel_note_total_reason'] ?? null, self::TOTAL_REASONS, self::DEFAULTS['cancel_note_total_reason']),
            'cancel_note_partial_reason' => self::pick($stored['cancel_note_partial_reason'] ?? null, self::PARTIAL_REASONS, self::DEFAULTS['cancel_note_partial_reason']),
            'cancel_note_unaccepted' => self::pick($stored['cancel_note_unaccepted'] ?? null, self::UNACCEPTED, self::DEFAULTS['cancel_note_unaccepted']),
        ];
    }

    public function values(): array
    {
        return self::withDefaults($this->settings->section(self::SECTION));
    }

    public function reason(bool $total): string
    {
        return $this->values()[$total ? 'cancel_note_total_reason' : 'cancel_note_partial_reason'];
    }

    public function blocksUnaccepted(): bool
    {
        return $this->values()['cancel_note_unaccepted'] === 'bloquear';
    }

    public function issuesOnAcceptance(): bool
    {
        return $this->values()['cancel_note_unaccepted'] === 'al_aceptar';
    }

    private static function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }
}
