<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use Illuminate\Support\Str;

final class HotelbedsDestinations
{
    public const PLACES = [
        'lima' => ['Lima', -12.0464, -77.0428, 15],
        'miraflores' => ['Miraflores', -12.1211, -77.0297, 4],
        'cusco' => ['Cusco', -13.5320, -71.9675, 8],
        'cuzco' => ['Cusco', -13.5320, -71.9675, 8],
        'valle sagrado' => ['Valle Sagrado', -13.3047, -72.1160, 20],
        'urubamba' => ['Urubamba', -13.3047, -72.1160, 10],
        'ollantaytambo' => ['Ollantaytambo', -13.2584, -72.2633, 5],
        'machu picchu' => ['Machu Picchu', -13.1547, -72.5254, 5],
        'aguas calientes' => ['Aguas Calientes', -13.1547, -72.5254, 5],
        'arequipa' => ['Arequipa', -16.4090, -71.5375, 10],
        'colca' => ['Valle del Colca', -15.6381, -71.6014, 25],
        'chivay' => ['Chivay', -15.6381, -71.6014, 10],
        'puno' => ['Puno', -15.8402, -70.0219, 10],
        'paracas' => ['Paracas', -13.8333, -76.2500, 15],
        'ica' => ['Ica', -14.0678, -75.7286, 10],
        'huacachina' => ['Huacachina', -14.0875, -75.7626, 5],
        'nasca' => ['Nasca', -14.8356, -74.9328, 10],
        'nazca' => ['Nasca', -14.8356, -74.9328, 10],
        'iquitos' => ['Iquitos', -3.7437, -73.2516, 15],
        'puerto maldonado' => ['Puerto Maldonado', -12.5933, -69.1891, 30],
        'tambopata' => ['Tambopata', -12.5933, -69.1891, 40],
        'trujillo' => ['Trujillo', -8.1116, -79.0287, 12],
        'chiclayo' => ['Chiclayo', -6.7714, -79.8409, 12],
        'mancora' => ['Máncora', -4.1036, -81.0477, 12],
        'huaraz' => ['Huaraz', -9.5278, -77.5278, 12],
        'cajamarca' => ['Cajamarca', -7.1638, -78.5003, 10],
        'tarapoto' => ['Tarapoto', -6.4869, -76.3600, 12],
        'chachapoyas' => ['Chachapoyas', -6.2317, -77.8690, 15],
        'ayacucho' => ['Ayacucho', -13.1588, -74.2232, 10],
        'tacna' => ['Tacna', -18.0146, -70.2536, 10],
    ];

    public static function resolve(string $text): ?array
    {
        $raw = trim($text);

        if (preg_match('/^[A-Z]{3}$/', $raw) === 1) {
            return ['destination' => ['code' => $raw]];
        }

        $key = Str::of(Str::ascii($raw))->lower()->squish()->toString();
        $place = self::PLACES[$key] ?? null;

        if ($place === null) {
            foreach (self::PLACES as $name => $candidate) {
                if (str_contains($key, $name)) {
                    $place = $candidate;
                    break;
                }
            }
        }

        if ($place === null) {
            return null;
        }

        return ['geolocation' => ['latitude' => $place[1], 'longitude' => $place[2], 'radius' => $place[3], 'unit' => 'km']];
    }

    public static function names(): array
    {
        return array_values(array_unique(array_map(fn (array $place): string => $place[0], self::PLACES)));
    }
}
