<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Booking\Support\PassengerDocument;
use App\Domain\Documents\Support\AgencyLetterhead;
use App\Domain\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

final class RoomingWorkbook
{
    public const COLUMNS = ['Hotel', 'Reserva', 'Habitación', 'Tipo', 'Ocupación', 'Apellido paterno', 'Apellido materno', 'Nombres', 'Tipo de documento', 'Documento', 'Nacionalidad', 'Ingreso', 'Salida', 'Noches', 'Observaciones'];

    public function __construct(private readonly AgencyLetterhead $letterhead, private readonly AuditLogger $audit) {}

    public function rows(Collection $listIds): Collection
    {
        $lists = DB::table('ops_rooming_lists as l')->join('booking_reservations as r', 'r.id', '=', 'l.reservation_id')->leftJoin('catalog_providers as p', 'p.id', '=', 'l.hotel_provider_id')
            ->whereIn('l.id', $listIds->all())->whereNull('l.deleted_at')->orderBy('l.check_in')->orderBy('r.code')
            ->get(['l.id', 'l.hotel_name', 'l.check_in', 'l.check_out', 'r.code as reservation', 'p.name as provider']);
        $rooms = DB::table('ops_rooming_rooms')->whereIn('rooming_list_id', $lists->pluck('id')->all())->orderBy('room_number')->get(['id', 'rooming_list_id', 'room_number', 'room_type', 'capacity', 'status', 'hotel_note'])->groupBy('rooming_list_id');
        $guests = DB::table('ops_rooming_guests as g')->join('booking_passengers as b', 'b.id', '=', 'g.passenger_id')->whereIn('g.rooming_list_id', $lists->pluck('id')->all())
            ->orderByDesc('b.is_lead')->orderBy('b.seq')
            ->get(['g.room_id', 'b.full_name', 'b.given_names', 'b.paternal_surname', 'b.maternal_surname', 'b.doc_type', 'b.doc_number', 'b.nationality', 'b.pax_type', 'b.diet_notes'])->groupBy('room_id');

        return $lists->flatMap(function (object $list) use ($rooms, $guests): array {
            $nights = (int) CarbonImmutable::parse($list->check_in)->diffInDays(CarbonImmutable::parse($list->check_out));
            $hotel = $list->hotel_name ?: ($list->provider ?? 'Hotel por definir');

            return collect($rooms->get($list->id, []))->flatMap(function (object $room) use ($list, $guests, $nights, $hotel): array {
                $people = collect($guests->get($room->id, []));
                $adults = $people->where('pax_type', '<>', 'INF')->count();
                $occupancy = "{$adults} de ".(int) $room->capacity.($people->count() > $adults ? ' + '.($people->count() - $adults).' infante' : '');
                $roomNote = trim(implode(' · ', array_filter([$room->status === 'observada' ? 'Observada por el hotel' : null, $room->hotel_note])));
                $base = [$hotel, $list->reservation, (string) $room->room_number, (string) $room->room_type, $occupancy];

                if ($people->isEmpty()) {
                    return [[...$base, '', '', '', '', '', '', $list->check_in, $list->check_out, $nights, $roomNote === '' ? 'Habitación sin pasajeros asignados' : $roomNote]];
                }

                return $people->map(fn (object $guest): array => [
                    ...$base,
                    (string) ($guest->paternal_surname ?? ''),
                    (string) ($guest->maternal_surname ?? ''),
                    (string) ($guest->given_names ?: $guest->full_name),
                    (string) ($guest->doc_type ?? ''),
                    (string) (PassengerDocument::open($guest->doc_number) ?? ''),
                    (string) ($guest->nationality ?? ''),
                    $list->check_in,
                    $list->check_out,
                    $nights,
                    trim(implode(' · ', array_filter([$guest->pax_type === 'INF' ? 'Infante' : null, $guest->diet_notes ? 'Dieta: '.$guest->diet_notes : null, $roomNote ?: null]))),
                ])->all();
            })->all();
        })->values();
    }

    public function download(Collection $listIds, string $fileName, string $scope): Response
    {
        $rows = $this->rows($listIds);
        $agency = $this->letterhead->current();
        $path = tempnam(sys_get_temp_dir(), 'rml');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Rooming list');
        $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor(ltrim(strtoupper((string) $agency['brand']), '#'));
        $writer->addRow(Row::fromValuesWithStyle(self::COLUMNS, $header));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn (mixed $value): string|int => is_int($value) ? $value : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) === 1 ? CarbonImmutable::parse((string) $value)->format('d/m/Y') : (string) $value), $row)));
        }

        $writer->close();
        $content = (string) file_get_contents($path);
        @unlink($path);
        $this->audit->log('Rooming list', $scope, 'exportar_xlsx', null, $rows->count().' filas · '.$listIds->count().' listas');

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
