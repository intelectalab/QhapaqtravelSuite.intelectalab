<?php

declare(strict_types=1);

namespace App\Domain\Documents\Support;

use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Lang;

final class DocumentFormat
{
    public const BASE = 'es';

    public static function money(BigDecimal|string|null $value, string $currency): string
    {
        return $value === null ? '—' : Decimal::display(Decimal::money($value), $currency);
    }

    public static function text(string $key, array $replace = [], string $locale = self::BASE): string
    {
        $locale = Lang::has("documentos.{$key}", $locale, false) ? $locale : self::BASE;

        return (string) __("documentos.{$key}", $replace, $locale);
    }

    public static function date(?string $value, string $locale = self::BASE): string
    {
        return $value === null || $value === '' ? '—' : self::carbon($value, $locale)->translatedFormat($locale === self::BASE ? 'j M Y' : 'M j, Y');
    }

    public static function longDate(?string $value, string $locale = self::BASE): string
    {
        return $value === null || $value === '' ? '—' : self::carbon($value, $locale)->translatedFormat($locale === self::BASE ? 'j \d\e F \d\e Y' : 'F j, Y');
    }

    public static function dayTitle(string $value, string $locale = self::BASE): string
    {
        return ucfirst(self::carbon($value, $locale)->translatedFormat($locale === self::BASE ? 'l j \d\e F' : 'l, F j'));
    }

    public static function dateTime(?string $value, string $timezone, string $locale = self::BASE): string
    {
        return $value === null || $value === '' ? '—' : CarbonImmutable::parse($value)->setTimezone($timezone)->locale($locale)->translatedFormat($locale === self::BASE ? 'j M Y, H:i' : 'M j, Y, H:i');
    }

    public static function range(string $from, string $to, string $locale = self::BASE): string
    {
        $start = self::carbon($from, $locale);
        $end = self::carbon($to, $locale);

        if ($start->isSameDay($end)) {
            return self::longDate($from, $locale);
        }

        if ($locale !== self::BASE) {
            return match (true) {
                $start->isSameMonth($end) => $start->translatedFormat('F j').' – '.$end->translatedFormat('j, Y'),
                $start->isSameYear($end) => $start->translatedFormat('F j').' – '.$end->translatedFormat('F j, Y'),
                default => self::longDate($from, $locale).' – '.self::longDate($to, $locale),
            };
        }

        if ($start->isSameMonth($end)) {
            return $start->translatedFormat('j').' al '.$end->translatedFormat('j \d\e F \d\e Y');
        }

        return $start->isSameYear($end)
            ? $start->translatedFormat('j \d\e F').' al '.$end->translatedFormat('j \d\e F \d\e Y')
            : self::longDate($from).' al '.self::longDate($to);
    }

    public static function duration(string $from, string $to, string $locale = self::BASE): string
    {
        $days = (int) self::carbon($from)->diffInDays(self::carbon($to)) + 1;

        return $days === 1 ? self::units(1, 'dia', $locale) : self::units($days, 'dia', $locale).' · '.self::units($days - 1, 'noche', $locale);
    }

    public static function time(?string $value): ?string
    {
        return $value === null || $value === '' ? null : substr($value, 0, 5);
    }

    public static function pax(int $adults, int $children = 0, int $infants = 0, string $locale = self::BASE): string
    {
        return collect([[$adults, 'adulto'], [$children, 'nino'], [$infants, 'infante']])
            ->filter(fn (array $row): bool => $row[0] > 0)
            ->map(fn (array $row): string => self::units($row[0], $row[1], $locale))
            ->implode(', ') ?: '—';
    }

    public static function count(int $value, string $one, string $many): string
    {
        return $value.' '.($value === 1 ? $one : $many);
    }

    public static function units(int $value, string $unit, string $locale = self::BASE): string
    {
        $forms = Lang::has("documentos.unidades.{$unit}", $locale, false) ? (array) __("documentos.unidades.{$unit}", [], $locale) : (array) __("documentos.unidades.{$unit}", [], self::BASE);

        return self::count($value, (string) $forms[0], (string) $forms[1]);
    }

    public static function percent(BigDecimal|string $value): string
    {
        return str_replace('.', ',', (string) BigDecimal::of((string) $value)->strippedOfTrailingZeros()).' %';
    }

    public static function reservationStatus(string $status, string $locale = self::BASE): string
    {
        return self::label('reserva_estado', $status, $locale) ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function serviceStatus(string $status, string $locale = self::BASE): string
    {
        return self::label('servicio_estado', $status, $locale) ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function paymentStatus(string $status): string
    {
        return ['abierta' => 'Pendiente', 'parcial' => 'Pago parcial', 'vencida' => 'Vencida', 'pagada' => 'Pagada'][$status] ?? ucfirst($status);
    }

    public static function paxType(string $type, string $locale = self::BASE): string
    {
        return self::label('pax', $type, $locale) ?? $type;
    }

    public static function tint(string $hex, float $amount): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return sprintf('#%02x%02x%02x', (int) round($r + (255 - $r) * $amount), (int) round($g + (255 - $g) * $amount), (int) round($b + (255 - $b) * $amount));
    }

    private static function label(string $group, string $key, string $locale): ?string
    {
        foreach (array_unique([$locale, self::BASE]) as $candidate) {
            if (Lang::has("documentos.{$group}.{$key}", $candidate, false)) {
                return (string) __("documentos.{$group}.{$key}", [], $candidate);
            }
        }

        return null;
    }

    private static function carbon(string $value, string $locale = self::BASE): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($value, 0, 10))->locale($locale);
    }
}
