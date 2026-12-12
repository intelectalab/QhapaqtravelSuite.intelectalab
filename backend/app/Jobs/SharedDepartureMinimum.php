<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Crm\Support\Advisors;
use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Operations\Support\SharedDepartures;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Jobs\Concerns\NotifiesStaff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SharedDepartureMinimum extends TenantJob
{
    use NotifiesStaff;

    public const QUEUE = 'notifications';

    public const EVENT = 'salida_compartida.minimo';

    protected function run(): string
    {
        $hours = app(OperationsSettings::class)->sharedCutoffHours();
        $now = CarbonImmutable::now(app(TenantContext::class)->timezone());
        $short = DB::table('ops_shared_departures')->whereIn('status', SharedDepartures::LIVE)->whereColumn('seats_taken', '<', 'min_pax')->where('seats_taken', '>', 0)
            ->whereBetween('service_date', [$now->toDateString(), $now->addHours($hours)->addDay()->toDateString()])
            ->orderBy('service_date')->get(['id', 'code', 'label', 'service_date', 'service_time', 'seats_taken', 'min_pax'])
            ->filter(fn (object $departure): bool => $this->startsAt($departure)->subHours($hours)->lessThanOrEqualTo($now) && $this->startsAt($departure)->greaterThan($now))
            ->values();

        if ($short->isEmpty()) {
            return 'Las salidas compartidas en fecha de corte alcanzan su mínimo';
        }

        $users = app(Advisors::class)->all(['operations', 'manager'])->pluck('id')->map(fn (mixed $id): string => (string) $id);
        $sent = 0;

        foreach ($short as $departure) {
            $subject = "Salida compartida {$departure->code} sin el mínimo de pasajeros";
            $body = "{$departure->label} del ".$this->startsAt($departure)->format('d/m/Y H:i').": {$departure->seats_taken} de {$departure->min_pax} pasajeros. Decide si se opera, se junta con otra salida o se avisa a los clientes.";

            foreach ($users as $userId) {
                $sent += $this->notifyOnce(self::EVENT, $userId, 'ops_shared_departure', (string) $departure->id, $subject, $body, false) ? 1 : 0;
            }
        }

        return $this->warn(self::plural($short->count(), 'salida compartida sin mínimo', 'salidas compartidas sin mínimo').' · '.self::plural($sent, 'aviso', 'avisos'));
    }

    private function startsAt(object $departure): CarbonImmutable
    {
        return CarbonImmutable::parse($departure->service_date.' '.($departure->service_time ?? '00:00:00'), app(TenantContext::class)->timezone());
    }
}
