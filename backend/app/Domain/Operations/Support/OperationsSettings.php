<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Admin\Support\TenantSettings;

final class OperationsSettings
{
    public const DEFAULTS = [
        'supplier_response_hours' => 24,
        'noshow_notify_advisor' => true,
        'noshow_incident' => false,
        'b2b_agreement_email' => false,
        'quote_offers_in_documents' => false,
        'rest_gap_mode' => 'avisar',
        'portal_doc_notify' => 'nadie',
        'portal_doc_replace' => false,
        'qr_requires_in_progress' => false,
        'qr_offline' => true,
        'shared_auto_join' => true,
        'shared_split_language' => true,
        'shared_cutoff_hours' => 48,
        'docs_client_locale' => true,
        'schedule_warnings' => true,
        'schedule_default_min' => 60,
        'cash_advance_cap_pct' => 100,
        'b2b_white_label' => true,
        'cash_advance_in_profit' => true,
    ];

    public const MAX_SCHEDULE_DEFAULT_MIN = 720;

    public const MAX_CASH_ADVANCE_CAP_PCT = 300;

    public const REST_GAP_MODES = ['avisar', 'bloquear'];

    public const PORTAL_DOC_NOTIFY = ['nadie', 'asesor', 'asesor_operaciones'];

    public const SWITCHES = ['noshow_notify_advisor', 'noshow_incident', 'b2b_agreement_email', 'quote_offers_in_documents', 'portal_doc_replace', 'qr_requires_in_progress', 'qr_offline', 'shared_auto_join', 'shared_split_language', 'docs_client_locale', 'schedule_warnings', 'b2b_white_label', 'cash_advance_in_profit'];

    public const MAX_SHARED_CUTOFF_HOURS = 240;

    public const MAX_RESPONSE_HOURS = 240;

    private ?array $values = null;

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $stored): array
    {
        return [...self::DEFAULTS, ...$stored];
    }

    public function values(): array
    {
        return $this->values ??= self::withDefaults($this->settings->section('operations'));
    }

    public function supplierResponseHours(): int
    {
        $hours = $this->values()['supplier_response_hours'];

        return is_numeric($hours) ? max(1, min(self::MAX_RESPONSE_HOURS, (int) $hours)) : self::DEFAULTS['supplier_response_hours'];
    }

    public function responseHoursFor(mixed $providerHours): int
    {
        return is_numeric($providerHours) && (int) $providerHours > 0 ? (int) $providerHours : $this->supplierResponseHours();
    }

    public function enabled(string $switch): bool
    {
        return in_array($switch, self::SWITCHES, true) && (bool) $this->values()[$switch];
    }

    public function sharedCutoffHours(): int
    {
        $hours = $this->values()['shared_cutoff_hours'];

        return is_numeric($hours) ? max(0, min(self::MAX_SHARED_CUTOFF_HOURS, (int) $hours)) : self::DEFAULTS['shared_cutoff_hours'];
    }

    public function scheduleDefaultMinutes(): int
    {
        $minutes = $this->values()['schedule_default_min'];

        return is_numeric($minutes) ? max(5, min(self::MAX_SCHEDULE_DEFAULT_MIN, (int) $minutes)) : self::DEFAULTS['schedule_default_min'];
    }

    public function cashAdvanceCapPct(): int
    {
        $pct = $this->values()['cash_advance_cap_pct'];

        return is_numeric($pct) ? max(0, min(self::MAX_CASH_ADVANCE_CAP_PCT, (int) $pct)) : self::DEFAULTS['cash_advance_cap_pct'];
    }

    public function restGapBlocks(): bool
    {
        return $this->values()['rest_gap_mode'] === 'bloquear';
    }

    public function portalDocNotify(): string
    {
        $mode = (string) $this->values()['portal_doc_notify'];

        return in_array($mode, self::PORTAL_DOC_NOTIFY, true) ? $mode : self::DEFAULTS['portal_doc_notify'];
    }

    public function noShowRules(): array
    {
        $values = $this->values();

        return [
            'notify_advisor' => (bool) $values['noshow_notify_advisor'],
            'incident' => (bool) $values['noshow_incident'],
        ];
    }
}
