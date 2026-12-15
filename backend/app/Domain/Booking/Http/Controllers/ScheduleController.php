<?php

declare(strict_types=1);

namespace App\Domain\Booking\Http\Controllers;

use App\Domain\Booking\Support\ScheduleConflicts;
use App\Domain\Crm\Support\Portfolio;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ScheduleController
{
    public function __construct(private readonly ScheduleConflicts $conflicts, private readonly AuditLogger $audit) {}

    public function reservation(Request $request, string $code): JsonResponse
    {
        $reservation = $this->reservationRow($request, $code);

        return response()->json(['data' => $this->reservationState($reservation)]);
    }

    public function reservationTimes(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_time' => ['nullable', 'date_format:H:i'],
        ], [
            'arrival_time.*' => 'Escribe la hora de llegada del vuelo como 09:30.',
            'departure_time.*' => 'Escribe la hora del vuelo de regreso como 18:45.',
        ]);
        $reservation = $this->reservationRow($request, $code);
        $before = trim(substr((string) $reservation->arrival_time, 0, 5).' / '.substr((string) $reservation->departure_time, 0, 5), ' /');
        DB::table('booking_reservations')->where('id', $reservation->id)->update(['arrival_time' => $data['arrival_time'] ?? null, 'departure_time' => $data['departure_time'] ?? null, 'updated_by' => $this->user($request)->getKey(), 'updated_at' => now()]);
        $this->audit->log('Reserva', (string) $reservation->code, 'horas_de_vuelo', $before === '' ? null : $before, trim(($data['arrival_time'] ?? '').' / '.($data['departure_time'] ?? ''), ' /') ?: null);

        return response()->json(['data' => $this->reservationState($this->reservationRow($request, $code))]);
    }

    public function reservationAck(Request $request, string $code): JsonResponse
    {
        $keys = $this->keys($request);
        $reservation = $this->reservationRow($request, $code);
        $known = array_column($this->conflicts->forReservation((string) $reservation->id)['items'], 'key');
        $acknowledged = array_values(array_unique([...array_intersect((array) json_decode((string) $reservation->schedule_ack, true), $known), ...array_intersect($keys, $known)]));
        DB::table('booking_reservations')->where('id', $reservation->id)->update(['schedule_ack' => json_encode($acknowledged), 'updated_at' => now()]);
        $this->audit->log('Reserva', (string) $reservation->code, 'revisar_cruces', null, count($keys).' avisos de horario revisados');

        return response()->json(['data' => $this->reservationState($this->reservationRow($request, $code))]);
    }

    public function quoteAck(Request $request, string $code): JsonResponse
    {
        $keys = $this->keys($request);
        $user = $this->user($request);
        $quote = Portfolio::scope(DB::table('quote_quotes')->whereNull('deleted_at'), $user, 'owner_id')->where('code', $code)->first(['id', 'code', 'current_version_id', 'arrival_time', 'departure_time'])
            ?? throw Portfolio::missing($user, 'quote_quotes', $code, 'La cotización no existe.', 'Esta cotización');
        $version = DB::table('quote_versions')->where('id', $quote->current_version_id)->first(['id', 'schedule_ack']) ?? throw ApiException::notFound('La cotización no tiene versión vigente.');
        $lines = DB::table('quote_items')->where('quote_version_id', $version->id)->orderBy('line_no')->get(['product_id', 'service_date', 'service_time'])
            ->map(fn (object $item): array => ['product_id' => (string) $item->product_id, 'date' => (string) $item->service_date, 'service_time' => $item->service_time === null ? null : substr((string) $item->service_time, 0, 5)]);
        $warnings = $this->conflicts->forQuoteLines($lines, $quote->arrival_time === null ? null : (string) $quote->arrival_time, $quote->departure_time === null ? null : (string) $quote->departure_time);
        $known = array_column($warnings, 'key');
        $acknowledged = array_values(array_unique([...array_intersect((array) json_decode((string) $version->schedule_ack, true), $known), ...array_intersect($keys, $known)]));
        DB::table('quote_versions')->where('id', $version->id)->update(['schedule_ack' => json_encode($acknowledged), 'updated_at' => now()]);
        $this->audit->log('Cotización', (string) $quote->code, 'revisar_cruces', null, count($keys).' avisos de horario revisados');

        return response()->json(['data' => ScheduleConflicts::withAck($warnings, json_encode($acknowledged))]);
    }

    private function reservationState(object $reservation): array
    {
        return [
            'code' => $reservation->code,
            'arrival_time' => $reservation->arrival_time === null ? null : substr((string) $reservation->arrival_time, 0, 5),
            'departure_time' => $reservation->departure_time === null ? null : substr((string) $reservation->departure_time, 0, 5),
            ...$this->conflicts->forReservation((string) $reservation->id),
        ];
    }

    private function keys(Request $request): array
    {
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:50'],
            'keys.*' => ['string', 'size:16'],
        ], ['keys.*' => 'Indica qué avisos revisaste.']);

        return array_values(array_unique($data['keys']));
    }

    private function reservationRow(Request $request, string $code): object
    {
        $user = $this->user($request);

        return Portfolio::scope(DB::table('booking_reservations')->whereNull('deleted_at'), $user, 'owner_id')->where('code', $code)->first(['id', 'code', 'arrival_time', 'departure_time', 'schedule_ack'])
            ?? throw Portfolio::missing($user, 'booking_reservations', $code, 'La reserva no existe.', 'Esta reserva');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
