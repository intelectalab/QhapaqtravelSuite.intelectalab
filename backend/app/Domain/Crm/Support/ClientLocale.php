<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Site\Support\SiteLocale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ClientLocale
{
    public const LOCALES = ['es', 'en'];

    public const MODES = ['es' => 'Español', 'en' => 'Inglés', 'pais' => 'Según el país del cliente'];

    public const DEFAULT_MODE = 'es';

    public const SETTING = 'client_locale';

    private const SPANISH_COUNTRIES = ['PE', 'PERU', 'AR', 'ARGENTINA', 'BO', 'BOLIVIA', 'CL', 'CHILE', 'CO', 'COLOMBIA', 'CR', 'COSTA RICA', 'CU', 'CUBA', 'EC', 'ECUADOR', 'SV', 'EL SALVADOR', 'ES', 'ESPANA', 'GT', 'GUATEMALA', 'HN', 'HONDURAS', 'MX', 'MEXICO', 'NI', 'NICARAGUA', 'PA', 'PANAMA', 'PY', 'PARAGUAY', 'PR', 'PUERTO RICO', 'DO', 'REPUBLICA DOMINICANA', 'UY', 'URUGUAY', 'VE', 'VENEZUELA'];

    public function __construct(private readonly TenantSettings $settings) {}

    public function mode(): string
    {
        $mode = (string) ($this->settings->section('general')[self::SETTING] ?? self::DEFAULT_MODE);

        return array_key_exists($mode, self::MODES) ? $mode : self::DEFAULT_MODE;
    }

    public function forClient(?string $clientId): string
    {
        $row = filled($clientId) && Str::isUuid((string) $clientId) ? DB::table('crm_clients')->where('id', $clientId)->first(['preferred_locale', 'country']) : null;

        return $this->pick($row);
    }

    public function forEmail(?string $email): string
    {
        $email = Str::lower(trim((string) $email));
        $row = $email === '' ? null : DB::table('crm_clients')->whereNull('deleted_at')->where('email_norm', $email)->orderByRaw('preferred_locale is null')->first(['preferred_locale', 'country']);

        return $this->pick($row);
    }

    public function forReservation(string $reservationId): string
    {
        return $this->forClient(DB::table('booking_reservations')->where('id', $reservationId)->value('client_id'));
    }

    public function forSiteVisitor(?string $clientId = null): string
    {
        $site = app(SiteLocale::class);

        return $site->translated() ? $site->current() : ($clientId === null ? SiteLocale::BASE : $this->forClient($clientId));
    }

    public function fallback(?string $country): string
    {
        $mode = $this->mode();

        if ($mode !== 'pais') {
            return $mode;
        }

        $country = Str::upper(Str::ascii(trim((string) $country)));

        return $country === '' || in_array($country, self::SPANISH_COUNTRIES, true) ? 'es' : 'en';
    }

    public static function link(string $url, string $locale): string
    {
        return $locale === SiteLocale::BASE ? $url : $url.(str_contains($url, '?') ? '&' : '?').'lang='.$locale;
    }

    private function pick(?object $row): string
    {
        if ($row !== null && in_array($row->preferred_locale, self::LOCALES, true)) {
            return (string) $row->preferred_locale;
        }

        return $this->fallback($row?->country);
    }
}
