<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Fiscal\Ruc;

final class ClientDocument
{
    public const TYPES = ['DNI', 'RUC', 'PASAPORTE', 'CE'];

    public static function normalize(string $kind, string $type, string $number, string $country, ?string $current = null): string
    {
        $number = preg_replace('/\s+/', '', $number) ?? '';

        if ($number === '') {
            throw ApiException::unprocessable('CRM-BR-15', 'Escribe el número de documento.');
        }

        if ($type === 'DNI' && ! preg_match('/^\d{8}$/', $number)) {
            throw ApiException::unprocessable('CRM-BR-15', 'El DNI tiene 8 dígitos.');
        }

        $rucError = $type === 'RUC' ? Ruc::error($number, $current) : null;

        if ($rucError !== null) {
            throw ApiException::unprocessable('CRM-BR-15', $rucError);
        }

        if ($kind === 'empresa' && $country === 'Perú' && $type !== 'RUC') {
            throw ApiException::unprocessable('CRM-BR-15', 'Una empresa en Perú se registra con RUC.');
        }

        return strtoupper($number);
    }

    public static function phoneNorm(?string $phone): ?string
    {
        return PhoneNumber::e164($phone);
    }
}
