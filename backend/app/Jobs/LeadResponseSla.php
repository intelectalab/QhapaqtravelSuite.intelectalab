<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Crm\Support\LeadResponseClock;
use App\Domain\Crm\Support\LeadSettings;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Jobs\Concerns\NotifiesStaff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LeadResponseSla extends TenantJob
{
    use NotifiesStaff;

    public const QUEUE = 'notifications';

    protected function run(): string
    {
        $settings = app(LeadSettings::class);

        if (! $settings->alertsEnabled()) {
            return 'Avisos de primera respuesta apagados en la agencia';
        }

        $clock = app(LeadResponseClock::class);
        $now = Carbon::now();
        $timezone = app(TenantContext::class)->timezone();
        $leads = DB::table('crm_leads')->whereNull('deleted_at')->whereNull('first_contact_at')->whereIn('status', LeadResponseClock::OPEN)
            ->whereRaw('coalesce(assigned_at, created_at) >= ?', [$now->copy()->subDays(LeadResponseClock::ALERT_WINDOW_DAYS)])
            ->orderBy('created_at')->get(['id', 'code', 'full_name', 'status', 'owner_id', 'channel_code', 'created_at', 'assigned_at', 'first_contact_at']);
        $managers = $this->managers();
        $counts = ['despacho' => 0, 'respuesta' => 0, 'escalado' => 0];

        foreach ($leads as $lead) {
            $state = $clock->state($lead, $now);

            if ($state === null || ! $state['late']) {
                continue;
            }

            $since = Carbon::parse($state['started_at'])->setTimezone($timezone)->format('d/m H:i');

            if ($state['stage'] === 'despacho') {
                $sent = $this->notifyAll('lead.despacho_vencido', $managers, $lead, "{$lead->code} · sin despachar", "{$lead->full_name} espera en la cola desde el {$since}. El plazo para asignarlo es de {$state['minutes']} min.");
                $counts['despacho'] += $sent > 0 ? 1 : 0;

                continue;
            }

            $sent = $this->notifyAll('lead.primera_respuesta_vencida', [(string) $lead->owner_id], $lead, "{$lead->code} · sin primer contacto", "{$lead->full_name} te espera desde el {$since}. El plazo para el primer contacto es de {$state['minutes']} min.");
            $counts['respuesta'] += $sent > 0 ? 1 : 0;

            if ($state['escalated'] && $settings->escalates()) {
                $owner = (string) DB::table('iam_users')->where('id', $lead->owner_id)->value('name');
                $sent = $this->notifyAll('lead.primera_respuesta_escalada', $this->bosses((string) $lead->owner_id, $managers), $lead, "{$lead->code} · {$owner} no lo contacta", "{$lead->full_name} está asignado desde el {$since} y pasó el doble del plazo ({$state['minutes']} min) sin primer contacto.");
                $counts['escalado'] += $sent > 0 ? 1 : 0;
            }
        }

        return self::summary([
            $counts['despacho'] ? self::plural($counts['despacho'], 'consulta sin asignar', 'consultas sin asignar') : null,
            $counts['respuesta'] ? self::plural($counts['respuesta'], 'consulta sin primer contacto', 'consultas sin primer contacto') : null,
            $counts['escalado'] ? self::plural($counts['escalado'], 'aviso al jefe', 'avisos al jefe') : null,
        ], 'Consultas dentro del plazo de primera respuesta');
    }

    private function notifyAll(string $event, array $recipients, object $lead, string $subject, string $body): int
    {
        $sent = 0;

        foreach (array_unique(array_filter($recipients)) as $userId) {
            $sent += $this->notifyOnce($event, $userId, 'lead', (string) $lead->id, $subject, $body, false) ? 1 : 0;
        }

        return $sent;
    }

    private function bosses(string $ownerId, array $managers): array
    {
        $today = $this->today()->toDateString();
        $leaders = DB::table('crm_sales_team_members as m')->join('crm_sales_teams as t', 't.id', '=', 'm.team_id')
            ->where('m.user_id', $ownerId)->where('m.valid_from', '<=', $today)
            ->where(fn ($query) => $query->whereNull('m.valid_to')->orWhere('m.valid_to', '>=', $today))
            ->whereNotNull('t.leader_id')->where('t.leader_id', '<>', $ownerId)
            ->pluck('t.leader_id')->map(fn (mixed $id): string => (string) $id)->all();

        return $leaders !== [] ? $leaders : array_values(array_diff($managers, [$ownerId]));
    }
}
