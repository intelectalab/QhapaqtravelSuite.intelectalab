<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Platform\Actions\ChangeTenantStatus;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\ReadOnlyWindow;
use App\Domain\Platform\Support\TenantNotice;
use App\Domain\Showcase\Actions\ManageAccessPasses;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ExpireAccessPasses extends PlatformJob
{
    public const QUEUE = 'default';

    protected function run(): string
    {
        $today = Carbon::parse($this->today()->toDateString(), 'America/Lima');
        $expired = $this->expire($today);
        $suspended = $this->suspend($today);
        $text = self::summary([
            $expired ? self::plural($expired, 'pase vencido', 'pases vencidos') : null,
            $suspended ? self::plural($suspended, 'agencia suspendida', 'agencias suspendidas').' sin plan' : null,
        ], 'Sin pases por vencer');

        return $suspended > 0 ? $this->warn($text) : $text;
    }

    private function expire(Carbon $today): int
    {
        $rows = DB::connection('pgsql_platform')->table('platform_access_passes as p')->leftJoin('plans as pl', 'pl.id', '=', 'p.convert_to_plan_id')
            ->where('p.status', 'activo')->where('p.ends_on', '<', $today->toDateString())->orderBy('p.ends_on')
            ->get(['p.code', 'p.tenant_id', 'p.ends_on', 'pl.name as plan_name']);
        $count = 0;

        foreach ($rows as $row) {
            if (! app(ManageAccessPasses::class)->expire((string) $row->code, $today)) {
                continue;
            }

            $count++;
            $state = ReadOnlyWindow::state((string) $row->tenant_id, $today);
            $offer = $row->plan_name ? "Te sugerimos continuar con el plan {$row->plan_name}." : 'Elige un plan para seguir usando esas funciones.';
            $body = 'Tu pase terminó el '.Carbon::parse($row->ends_on)->format('d/m/Y').' y sus funciones dejaron de estar disponibles. '
                .($state === null ? '' : 'La cuenta queda en solo lectura hasta el '.Carbon::parse($state['until'])->format('d/m/Y').': puedes consultar y exportar tus datos. ')
                ."Tus datos se conservan. {$offer} Actívalo desde Suscripción o escríbenos.";
            app(TenantNotice::class)->send((string) $row->tenant_id, 'Tu pase terminó', $body);
        }

        return $count;
    }

    private function suspend(Carbon $today): int
    {
        $db = DB::connection('pgsql_platform');
        $rows = $db->table('platform_access_passes as p')->join('tenants as t', 't.id', '=', 'p.tenant_id')
            ->where('p.status', 'vencido')->where('t.status', '<>', 'suspendido')
            ->whereNotExists(fn ($query) => $query->from('platform_access_passes as n')->whereColumn('n.tenant_id', 'p.tenant_id')->whereColumn('n.created_at', '>', 'p.created_at'))
            ->whereNotExists(fn ($query) => $query->from('subscriptions as s')->whereColumn('s.tenant_id', 'p.tenant_id')->whereNotIn('s.status', ReadOnlyWindow::ENDED))
            ->whereNotExists(fn ($query) => $query->from('audit_events as a')->whereNull('a.tenant_id')->where('a.entity', 'Pase')->whereColumn('a.entity_id', 'p.code')->where('a.action', 'cerrar'))
            ->get(['p.code', 'p.tenant_id']);
        $count = 0;

        foreach ($rows as $row) {
            if (ReadOnlyWindow::state((string) $row->tenant_id, $today) !== null) {
                continue;
            }

            $db->transaction(function () use ($row): void {
                app(ChangeTenantStatus::class)->suspend(Tenant::on('pgsql_platform')->findOrFail($row->tenant_id), 'El pase terminó y venció el periodo de solo lectura sin contratar un plan.');
                app(ManageAccessPasses::class)->close((string) $row->code);
            });
            app(TenantNotice::class)->send((string) $row->tenant_id, 'Tu cuenta quedó suspendida', 'Terminó el periodo de solo lectura de tu pase sin un plan contratado. Tus datos se conservan: escríbenos para activar tu plan.');
            $count++;
        }

        return $count;
    }
}
