<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

final class QuotaBrakeExemptions
{
    public const KEY = 'quota_brake';

    public const CATALOG = [
        'seguridad' => ['label' => 'Avisos de seguridad', 'detail' => 'Códigos de acceso, cambios de contraseña y alertas de inicio de sesión.', 'events' => [], 'prefixes' => ['seguridad.'], 'default' => true],
        'invitaciones' => ['label' => 'Invitaciones de usuarios', 'detail' => 'El correo con el que una persona activa su cuenta en la agencia.', 'events' => ['usuario.invitado'], 'prefixes' => [], 'default' => true],
        'arco' => ['label' => 'Solicitudes de datos personales', 'detail' => 'Avisos de solicitudes de acceso, rectificación, cancelación u oposición (Ley 29733).', 'events' => ['arco.solicitud'], 'prefixes' => [], 'default' => true],
        'incidencias' => ['label' => 'Incidencias críticas', 'detail' => 'Avisos al equipo cuando un servicio en curso tiene una incidencia crítica.', 'events' => ['incidencia.critica'], 'prefixes' => [], 'default' => false],
    ];

    public static function enabled(): array
    {
        $stored = (array) (PlatformSettings::read(self::KEY)['exempt'] ?? []);

        return array_values(array_filter(array_keys(self::CATALOG), fn (string $key): bool => array_key_exists($key, $stored) ? $stored[$key] === true : self::CATALOG[$key]['default']));
    }

    public static function covers(string $event): bool
    {
        foreach (self::enabled() as $key) {
            $rule = self::CATALOG[$key];

            if (in_array($event, $rule['events'], true)) {
                return true;
            }

            foreach ($rule['prefixes'] as $prefix) {
                if (str_starts_with($event, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function summary(): array
    {
        $enabled = self::enabled();

        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => self::CATALOG[$key]['label'],
            'detail' => self::CATALOG[$key]['detail'],
            'exempt' => in_array($key, $enabled, true),
            'default' => self::CATALOG[$key]['default'],
        ], array_keys(self::CATALOG));
    }

    public static function store(array $exempt, string $actorId): void
    {
        PlatformSettings::write(self::KEY, ['exempt' => array_map(fn (string $key): bool => in_array($key, $exempt, true), array_combine(array_keys(self::CATALOG), array_keys(self::CATALOG)))], $actorId);
    }
}
