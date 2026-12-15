<?php

declare(strict_types=1);

namespace App\Domain\Operations\Http\Controllers;

use App\Domain\Documents\Support\DocumentDraft;
use App\Domain\Documents\Support\DocumentStore;
use App\Domain\Documents\Support\RouteSheet;
use App\Domain\Operations\Support\PickupList;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RouteSheetController
{
    public function __construct(private readonly RouteSheet $sheets, private readonly DocumentStore $store, private readonly AuditLogger $audit) {}

    public function departure(Request $request, string $code): Response|JsonResponse
    {
        $id = DB::table('ops_shared_departures')->where('code', $code)->value('id') ?? throw ApiException::notFound('La salida compartida no existe.');

        return $this->respond($request, $this->sheets->forDeparture((string) $id));
    }

    public function assignment(Request $request, string $id): Response|JsonResponse
    {
        return $this->respond($request, $this->sheets->forAssignment((string) $this->assignmentRow($id)->id));
    }

    public function pickup(Request $request, string $id, PickupList $pickups): JsonResponse
    {
        $row = $this->assignmentRow($id);
        $data = $request->validate([
            'pickup_point' => ['nullable', 'string', 'max:200'],
            'pickup_address' => ['nullable', 'string', 'max:200'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
        ], [
            'pickup_point.*' => 'El punto de recojo admite hasta 200 caracteres.',
            'pickup_address.*' => 'La dirección admite hasta 200 caracteres.',
            'pickup_time.*' => 'Escribe la hora de recojo en formato 24 h, por ejemplo 05:30.',
        ]);

        if (in_array($row->status, ['completada', 'cancelada'], true)) {
            throw ApiException::conflict('ASSIGNMENT_STATE', 'La asignación ya terminó o está cancelada; su recojo ya no se cambia.');
        }

        $values = [
            'pickup_point' => filled($data['pickup_point'] ?? null) ? Str::squish((string) $data['pickup_point']) : null,
            'pickup_address' => filled($data['pickup_address'] ?? null) ? Str::squish((string) $data['pickup_address']) : null,
            'pickup_time' => filled($data['pickup_time'] ?? null) ? $data['pickup_time'].':00' : null,
        ];
        $before = $this->describe($row);
        DB::table('ops_assignments')->where('id', $row->id)->update([...$values, 'updated_at' => now()]);
        $after = $this->describe((object) $values);

        if ($before !== $after) {
            $this->audit->log('Asignación', (string) $row->reference, 'editar_recojo', $before, $after);
        }

        $fresh = DB::table('ops_assignments')->where('id', $row->id)->first(['pickup_point', 'pickup_address', 'pickup_time']);
        $stop = $pickups->forAssignment((string) $row->id)[0] ?? null;

        return response()->json(['data' => [
            'id' => (string) $row->id,
            'pickup_point' => $fresh->pickup_point,
            'pickup_address' => $fresh->pickup_address,
            'pickup_time' => $fresh->pickup_time === null ? null : substr((string) $fresh->pickup_time, 0, 5),
            'resolved' => $stop === null ? null : ['point' => $stop['point'], 'address' => $stop['address'], 'time' => $stop['time'], 'source' => $stop['source'], 'source_label' => PickupList::SOURCES[$stop['source']]],
        ]]);
    }

    private function respond(Request $request, DocumentDraft $draft): Response|JsonResponse
    {
        $document = $this->store->store($draft);

        if ($document->fresh) {
            $this->audit->log('Hoja de ruta', (string) $draft->data['run']['code'], 'generar', null, $document->fileName);
        }

        return $this->store->respond($document, $request);
    }

    private function assignmentRow(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->whereNull('o.deleted_at')->where('a.id', $id)
            ->first(['a.id', 'a.status', 'a.pickup_point', 'a.pickup_address', 'a.pickup_time', DB::raw("o.code || ' · ' || s.code as reference")]) : null;

        return $row ?? throw ApiException::notFound('La asignación no existe.');
    }

    private function describe(object $row): ?string
    {
        $text = implode(' · ', array_filter([$row->pickup_point, $row->pickup_address, $row->pickup_time ? substr((string) $row->pickup_time, 0, 5) : null]));

        return $text === '' ? null : $text;
    }
}
