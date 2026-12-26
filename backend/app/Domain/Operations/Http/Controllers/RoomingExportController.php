<?php

declare(strict_types=1);

namespace App\Domain\Operations\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\RoomingWorkbook;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\SupplierPortal\Support\SupplierAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RoomingExportController
{
    public function __construct(private readonly RoomingWorkbook $workbook) {}

    public function list(string $id): Response
    {
        $list = Str::isUuid($id) ? DB::table('ops_rooming_lists as l')->join('booking_reservations as r', 'r.id', '=', 'l.reservation_id')->whereNull('l.deleted_at')->where('l.id', $id)->first(['l.id', 'l.sent_version', 'r.code']) : null;

        if ($list === null) {
            throw ApiException::notFound('La lista de habitaciones no existe.');
        }

        return $this->workbook->download(collect([(string) $list->id]), "rooming-{$list->code}-v".max(1, (int) $list->sent_version).'.xlsx', (string) $list->code);
    }

    public function date(Request $request): Response
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'hotel' => ['nullable', 'uuid'],
        ], ['date.*' => 'Elige la fecha de ingreso.', 'hotel.*' => 'Elige un hotel del catálogo.']);
        $ids = DB::table('ops_rooming_lists')->whereNull('deleted_at')->where('check_in', $data['date'])
            ->when($data['hotel'] ?? null, fn ($query, string $hotel) => $query->where('hotel_provider_id', $hotel))->pluck('id')->map(fn (mixed $id): string => (string) $id);

        if ($ids->isEmpty()) {
            throw ApiException::unprocessable('OPS-BR-34', 'No hay listas de habitaciones con ingreso el '.CarbonImmutable::parse($data['date'])->format('d/m/Y').(isset($data['hotel']) ? ' en ese hotel' : '').'.');
        }

        return $this->workbook->download($ids, 'rooming-'.$data['date'].'.xlsx', 'ingresos '.$data['date']);
    }

    public function supplier(Request $request, string $id): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $list = SupplierAccount::of($user)->roomingList($id);

        return $this->workbook->download(collect([(string) $list->id]), "rooming-{$list->reservation_code}-v".max(1, (int) $list->sent_version).'.xlsx', (string) $list->reservation_code);
    }
}
