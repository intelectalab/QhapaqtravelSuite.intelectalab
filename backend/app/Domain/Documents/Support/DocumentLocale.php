<?php

declare(strict_types=1);

namespace App\Domain\Documents\Support;

use App\Domain\Crm\Support\ClientLocale;
use App\Domain\Operations\Support\OperationsSettings;

final class DocumentLocale
{
    public const SETTING = 'docs_client_locale';

    public function __construct(private readonly ClientLocale $clients, private readonly OperationsSettings $settings) {}

    public function forReservation(string $reservationId): string
    {
        if (! $this->settings->enabled(self::SETTING)) {
            return DocumentFormat::BASE;
        }

        $locale = $this->clients->forReservation($reservationId);

        return in_array($locale, ClientLocale::LOCALES, true) ? $locale : DocumentFormat::BASE;
    }

    public static function within(string $locale, callable $callback): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }
}
