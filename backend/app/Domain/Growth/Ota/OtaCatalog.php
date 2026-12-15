<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota;

use App\Domain\Platform\Support\ProductName;

final class OtaCatalog
{
    public const REAL = ['viator', 'getyourguide', 'civitatis'];

    public const PROTOCOLS = [
        'viator' => [
            'label' => 'Viator',
            'protocol' => 'API de proveedor de Viator (Reservation System API v2)',
            'credentials' => 'agencia',
            'account_label' => 'Supplier ID de Viator',
            'key_label' => 'API key que Viator asignó a tu cuenta',
            'push' => 'aviso',
            'portal' => 'Viator Management Center › Bookings',
            'sandbox' => 'https://toursgds.sandbox.viator.com',
            'production' => 'https://www.toursgds.com',
            'activation' => 'Viator aprueba a la plataforma como sistema de reservas y certifica la conexión con productos de prueba en su sandbox; después entrega la clave de producción de cada operador. No publica plazos: cuenta con varias semanas.',
        ],
        'getyourguide' => [
            'label' => 'GetYourGuide',
            'protocol' => 'API de proveedor de GetYourGuide (Supplier API)',
            'credentials' => 'plataforma',
            'account_label' => 'Supplier ID en GetYourGuide (opcional)',
            'key_label' => null,
            'push' => 'disponibilidad',
            'portal' => 'GetYourGuide Supplier Portal › Bookings',
            'sandbox' => 'https://supplier-api.getyourguide.com',
            'production' => 'https://supplier-api.getyourguide.com',
            'activation' => 'GetYourGuide revisa que la plataforma responda los cinco servicios obligatorios y entrega un usuario y contraseña únicos para toda la plataforma. Luego cada agencia elige la plataforma en Supplier Administration y pega el código de cada producto. No publica plazos.',
        ],
        'civitatis' => [
            'label' => 'Civitatis',
            'protocol' => 'Estándar OCTO (API de operador de actividades)',
            'credentials' => 'emitida',
            'account_label' => 'Código de proveedor en Civitatis (opcional)',
            'key_label' => null,
            'push' => 'ninguno',
            'portal' => 'Extranet de proveedores de Civitatis',
            'sandbox' => null,
            'production' => null,
            'activation' => 'La plataforma aprueba la certificación OCTO; la agencia, registrada como proveedor en Civitatis, pide la conexión a su Destination Manager, Civitatis prueba una reserva en sandbox y conecta los productos acordados. El mapeo toma unos días hábiles.',
        ],
    ];

    public const SETTLEMENT_COLUMNS = [
        'ref' => ['booking reference', 'booking ref', 'booking id', 'booking number', 'booking code', 'reference', 'reference number', 'gyg booking reference', 'viator booking reference', 'reseller reference', 'codigo de reserva', 'id de reserva', 'localizador', 'referencia', 'reserva'],
        'date' => ['travel date', 'tour date', 'activity date', 'date of travel', 'service date', 'event date', 'fecha de la actividad', 'fecha del servicio', 'fecha de viaje', 'fecha'],
        'currency' => ['currency', 'moneda', 'divisa'],
        'gross' => ['retail price', 'gross', 'gross amount', 'total price', 'customer price', 'price', 'precio de venta', 'pvp', 'importe bruto', 'bruto', 'venta'],
        'commission' => ['commission', 'commission amount', 'comision', 'importe comision'],
        'net' => ['net', 'net amount', 'net price', 'net rate', 'supplier net', 'amount to be paid', 'payout amount', 'amount payable', 'importe neto', 'neto', 'a pagar', 'importe a pagar'],
    ];

    public static function real(string $ota): bool
    {
        return in_array($ota, self::REAL, true);
    }

    public static function protocol(string $ota): ?array
    {
        return self::PROTOCOLS[$ota] ?? null;
    }

    public static function needsKey(string $ota): bool
    {
        return ! self::real($ota) || self::PROTOCOLS[$ota]['credentials'] === 'agencia';
    }

    public static function needsAccount(string $ota): bool
    {
        return $ota === 'viator';
    }

    public static function issuesToken(string $ota): bool
    {
        return (self::PROTOCOLS[$ota]['credentials'] ?? null) === 'emitida';
    }

    public static function productRef(string $ota, string $token, string $productCode, ?string $given): string
    {
        $given = trim((string) $given);

        if ($ota === 'getyourguide') {
            return "{$token}.{$productCode}";
        }

        return $given !== '' ? $given : $productCode;
    }

    public static function guide(string $ota, string $token, string $baseUrl): array
    {
        $definition = self::protocol($ota);

        if ($definition === null) {
            return [
                'protocol' => ProductName::text('Evento firmado de {producto}'),
                'endpoint' => "{$baseUrl}/webhooks/ota/{$ota}",
                'steps' => ['Configura en la OTA o en tu channel manager el envío de reservas a esta dirección.', 'Firma cada evento con la clave de la conexión (HMAC SHA-256) en la cabecera X-Ota-Signature.'],
            ];
        }

        $endpoint = match ($ota) {
            'viator' => "{$baseUrl}/ota/viator",
            'getyourguide' => "{$baseUrl}/ota/getyourguide",
            default => "{$baseUrl}/ota/civitatis/octo",
        };

        return [
            'protocol' => $definition['protocol'],
            'endpoint' => $endpoint,
            'steps' => match ($ota) {
                'viator' => ['En Viator, elige esta plataforma como tu sistema de reservas.', 'Copia aquí tu Supplier ID y la API key que te asignó Viator.', 'Relaciona cada producto: Viator los ve con el código que indiques en el mapeo.'],
                'getyourguide' => ['En GetYourGuide Supplier Administration, elige esta plataforma como sistema de reservas.', 'En cada opción de tu tour pega el código de producto que muestra el mapeo (empieza con '.$token.').', 'No necesitas clave: la conexión usa la cuenta de la plataforma.'],
                default => ['Pide a tu Destination Manager de Civitatis la conexión por OCTO.', 'Entrega a Civitatis la dirección y el token de acceso de esta conexión.', 'Civitatis consulta la disponibilidad cada pocas horas y envía las reservas al momento.'],
            },
        ];
    }
}
