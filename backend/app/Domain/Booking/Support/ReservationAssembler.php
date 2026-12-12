<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use App\Domain\Booking\Actions\Support\ServicesFromQuoteItem;
use App\Domain\Booking\Models\Reservation;
use App\Domain\Crm\Support\PersonName;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReservationAssembler
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ServicesFromQuoteItem $servicesFromItem,
    ) {}

    public function addServices(Reservation $reservation, object $item, ?string $departureId, string $discountPct, string $currency, string $fxRate, ?string $mainProviderId, int $seq, User $actor, bool $hold = true): int
    {
        $number = SequenceService::numberOf($reservation->code);
        $tenantId = $this->context->idOrFail();
        $rows = $this->servicesFromItem->build($item, $discountPct, $currency, $fxRate, $departureId, $mainProviderId);

        foreach ($rows as $index => $row) {
            $seq++;
            $serviceId = (string) DB::table('booking_reservation_services')->insertGetId([
                ...$row,
                'tenant_id' => $tenantId,
                'reservation_id' => $reservation->id,
                'code' => sprintf('RS-%d%02d', $number, $seq),
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            if ($hold && $departureId !== null && $index === 0) {
                DB::table('booking_inventory_holds')->insert([
                    'tenant_id' => $tenantId,
                    'departure_id' => $departureId,
                    'reservation_id' => $reservation->id,
                    'booking_service_id' => $serviceId,
                    'pax' => (int) $item->pax,
                    'status' => 'confirmada',
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                ]);
            }
        }

        if ($hold && $departureId !== null) {
            $pax = (int) $item->pax;
            DB::table('catalog_product_departures')->where('id', $departureId)->update([
                'sold' => DB::raw("sold + {$pax}"),
                'status' => DB::raw("case when sold + {$pax} >= capacity then 'completa' else status end"),
                'updated_by' => $actor->getKey(),
            ]);
        }

        return $seq;
    }

    public function placeholders(Reservation $reservation, int $adults, int $children, int $infants, bool $leadFromClient = false): void
    {
        $rows = [];
        $seq = 0;
        $tenantId = $this->context->idOrFail();
        $holder = $leadFromClient && $adults > 0 ? $this->holder($reservation) : [];

        foreach (['ADT' => $adults, 'CHD' => $children, 'INF' => $infants] as $type => $count) {
            for ($i = 1; $i <= $count; $i++) {
                $seq++;
                $rows[] = [
                    'tenant_id' => $tenantId,
                    'reservation_id' => $reservation->id,
                    'seq' => $seq,
                    'full_name' => "Pasajero {$type} {$i} (por completar)",
                    'pax_type' => $type,
                    'is_placeholder' => true,
                    'is_lead' => $seq === 1,
                    ...($seq === 1 ? $holder : []),
                ];
            }
        }

        if ($rows !== []) {
            DB::table('booking_passengers')->insert(array_shift($rows));
        }

        if ($rows !== []) {
            DB::table('booking_passengers')->insert($rows);
        }
    }

    private function holder(Reservation $reservation): array
    {
        $client = DB::table('crm_clients')->where('id', $reservation->client_id)->where('kind', 'persona')->whereNull('deleted_at')
            ->first(['name', 'given_names', 'paternal_surname', 'maternal_surname', 'doc_type', 'doc_number', 'country', 'birth_date', 'email', 'phone']);

        if ($client === null) {
            return [];
        }

        $docType = ['DNI' => 'DNI', 'CE' => 'CE', 'PASAPORTE' => 'Pasaporte'][$client->doc_type] ?? null;
        $age = $client->birth_date && $reservation->travel_from ? (int) CarbonImmutable::parse((string) $client->birth_date)->diffInYears(CarbonImmutable::parse((string) $reservation->travel_from)) : null;

        return [
            ...($client->given_names ? PersonName::values((array) $client) : ['full_name' => Str::limit((string) $client->name, 200, '')]),
            'doc_type' => $docType,
            'doc_number' => $docType === null ? null : PassengerDocument::seal($client->doc_number),
            'nationality' => $client->country,
            'birth_date' => $client->birth_date,
            'age' => $age,
            'email' => $client->email === null ? null : Str::limit(Str::lower((string) $client->email), 150, ''),
            'phone' => $client->phone === null ? null : Str::limit((string) $client->phone, 30, ''),
            'relationship' => 'Titular',
            'is_placeholder' => $docType === null || $client->birth_date === null,
        ];
    }

    public function sedeFor(string $ownerId, User $actor): ?string
    {
        return DB::table('iam_users')->where('id', $ownerId)->value('sede_id')
            ?? $actor->sede_id
            ?? DB::table('iam_sedes')->orderBy('created_at')->value('id');
    }

    public function channelFor(string $clientId): string
    {
        return match (mb_strtolower((string) DB::table('crm_clients')->where('id', $clientId)->value('segment_code'))) {
            'corporativo', 'grupos' => 'Corporativo',
            'b2b', 'agencia aliada' => 'B2B',
            default => 'Directo',
        };
    }
}
