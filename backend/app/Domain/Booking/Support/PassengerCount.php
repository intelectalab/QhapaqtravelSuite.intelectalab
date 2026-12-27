<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

final class PassengerCount
{
    public static function label(int $count): string
    {
        return $count === 1 ? '1 pasajero' : "{$count} pasajeros";
    }

    public static function named(string $name, int $count): string
    {
        $suffix = ' ('.self::label($count).')';

        return mb_substr($name, 0, 200 - mb_strlen($suffix)).$suffix;
    }

    public static function renamed(string $name, int $count): string
    {
        return mb_substr((string) preg_replace('/\(\d+ (?:pax|pasajeros?)\)/', '('.self::label($count).')', $name), 0, 200);
    }
}
