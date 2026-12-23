<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Platform\Support\TenantNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AccessPassReminder extends PlatformJob
{
    public const QUEUE = 'notifications';

    public const DAYS = [7, 3, 1];

    protected function run(): string
    {
        $today = $this->today();
        $dates = array_map(fn (int $days): string => $today->addDays($days)->toDateString(), self::DAYS);
        $rows = DB::connection('pgsql_platform')->table('platform_access_passes as p')->leftJoin('plans as pl', 'pl.id', '=', 'p.convert_to_plan_id')
            ->where('p.status', 'activo')->whereIn('p.ends_on', $dates)->orderBy('p.ends_on')->get(['p.tenant_id', 'p.ends_on', 'pl.name as plan_name']);
        $sent = 0;

        foreach ($rows as $row) {
            $left = self::DAYS[array_search((string) $row->ends_on, $dates, true)];
            $offer = $row->plan_name ? "Te sugerimos continuar con el plan {$row->plan_name}." : 'Elige el plan que mejor te acomode.';
            $sent += app(TenantNotice::class)->send((string) $row->tenant_id, $left === 1 ? 'Tu pase termina mañana' : "Tu pase termina en {$left} días",
                'Tu pase termina el '.Carbon::parse($row->ends_on)->format('d/m/Y').". Contrata un plan antes de esa fecha para no perder sus funciones. {$offer}") ? 1 : 0;
        }

        return $sent === 0 ? 'Sin pases por avisar' : self::plural($sent, 'aviso de fin de pase', 'avisos de fin de pase');
    }
}
