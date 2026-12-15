<?php

declare(strict_types=1);

namespace App\Domain\Documents\Support;

use App\Domain\Operations\Support\PickupList;
use Illuminate\Support\Facades\DB;

final class RouteSheet
{
    public const DOC_TYPE = 'hoja_ruta';

    private const LANGUAGES = ['ES' => 'Español', 'EN' => 'Inglés', 'PT' => 'Portugués', 'FR' => 'Francés', 'DE' => 'Alemán', 'IT' => 'Italiano'];

    public function __construct(private readonly AgencyLetterhead $agency, private readonly PickupList $pickups) {}

    public function forAssignment(string $assignmentId): DocumentDraft
    {
        $row = DB::table('ops_assignments as a')
            ->join('ops_orders as o', 'o.id', '=', 'a.order_id')
            ->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->where('a.id', $assignmentId)
            ->first(['a.id', 'a.shared_departure_id', 'a.service_date', 'a.service_time', 'a.service_label', 'a.guide_id', 'a.driver_id', 'a.vehicle_id', 'o.code as order_code', 's.code as service_code', 's.departure_id', 's.product_id'])
            ?? throw new \RuntimeException("Asignación {$assignmentId} inexistente.");

        if ($row->shared_departure_id !== null) {
            return $this->forDeparture((string) $row->shared_departure_id);
        }

        $meeting = ($row->departure_id ? DB::table('catalog_product_departures')->where('id', $row->departure_id)->value('meeting_point') : null)
            ?? ($row->product_id ? DB::table('catalog_products')->where('id', $row->product_id)->value('pickup_text') : null);

        return $this->draft('ops_assignments', (string) $row->id, [
            'code' => (string) $row->order_code,
            'kind' => 'Servicio privado',
            'reference' => "Orden {$row->order_code} · {$row->service_code}",
            'label' => (string) $row->service_label,
            'date' => (string) $row->service_date,
            'time' => $row->service_time,
            'language' => null,
            'meeting' => $meeting,
            'notes' => null,
        ], $row, $this->pickups->forAssignment((string) $row->id));
    }

    public function forDeparture(string $departureId): DocumentDraft
    {
        $row = DB::table('ops_shared_departures')->where('id', $departureId)->first() ?? throw new \RuntimeException("Salida {$departureId} inexistente.");

        return $this->draft('ops_shared_departures', (string) $row->id, [
            'code' => (string) $row->code,
            'kind' => 'Salida compartida',
            'reference' => (string) $row->code,
            'label' => (string) $row->label,
            'date' => (string) $row->service_date,
            'time' => $row->service_time,
            'language' => $row->language ? (self::LANGUAGES[strtoupper((string) $row->language)] ?? strtoupper((string) $row->language)) : null,
            'meeting' => $row->meeting_point,
            'notes' => trim((string) $row->notes) ?: null,
        ], $row, $this->pickups->forDeparture((string) $row->id));
    }

    private function draft(string $entityType, string $entityId, array $run, object $resources, array $stops): DocumentDraft
    {
        $agency = $this->agency->current();
        $guide = $resources->guide_id ? DB::table('ops_guides')->where('id', $resources->guide_id)->first(['full_name', 'phone']) : null;
        $driver = $resources->driver_id ? DB::table('ops_drivers')->where('id', $resources->driver_id)->first(['full_name', 'phone']) : null;
        $vehicle = $resources->vehicle_id ? DB::table('ops_vehicles')->where('id', $resources->vehicle_id)->first(['plate', 'vehicle_type', 'capacity']) : null;
        $total = (int) array_sum(array_column($stops, 'pax'));
        $date = DocumentFormat::longDate($run['date']);

        $data = [
            'locale' => DocumentFormat::BASE,
            'agency' => $agency,
            'document' => [
                'kind' => 'Hoja de ruta',
                'reference' => $run['reference'],
            ],
            'run' => [
                ...$run,
                'date' => $date,
                'day' => DocumentFormat::dayTitle($run['date']),
                'time' => DocumentFormat::time($run['time']),
            ],
            'crew' => [
                'guide' => $guide ? ['name' => (string) $guide->full_name, 'phone' => $guide->phone] : null,
                'driver' => $driver ? ['name' => (string) $driver->full_name, 'phone' => $driver->phone] : null,
                'vehicle' => $vehicle ? ['name' => trim("{$vehicle->vehicle_type} · placa {$vehicle->plate}"), 'capacity' => $vehicle->capacity === null ? null : (int) $vehicle->capacity] : null,
            ],
            'emergency' => $this->agency->emergency($agency),
            'total' => $total,
            'reservations' => (int) array_sum(array_map(fn (array $stop): int => count($stop['reservations']), $stops)),
            'over' => $vehicle !== null && $vehicle->capacity !== null && $total > (int) $vehicle->capacity,
            'attention' => collect($stops)->flatMap(fn (array $stop): array => $stop['reservations'])->flatMap(fn (array $item): array => $item['passengers'])->contains('attention', true),
            'stops' => $stops,
        ];

        return new DocumentDraft(self::DOC_TYPE, $entityType, $entityId, 'documents.route-sheet', "Hoja de ruta {$run['code']} · {$date}", "hoja-de-ruta-{$run['code']}-{$run['date']}.pdf", $data);
    }
}
