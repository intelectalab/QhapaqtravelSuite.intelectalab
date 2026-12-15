<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Iam\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LeadResponseClock
{
    public const OPEN = ['nuevo', 'contactado', 'calificado'];

    public const ALERT_WINDOW_DAYS = 7;

    public const PERIODS = [7, 30, 90];

    public function __construct(private readonly LeadSettings $settings, private readonly CrmCatalog $catalog) {}

    public function state(object $lead, ?Carbon $now = null): ?array
    {
        if (! in_array($lead->status, self::OPEN, true) || $lead->first_contact_at !== null) {
            return null;
        }

        $now ??= Carbon::now();
        $dispatch = $lead->owner_id === null;
        $started = Carbon::parse($dispatch ? $lead->created_at : ($lead->assigned_at ?? $lead->created_at));
        $minutes = $dispatch ? $this->settings->dispatchMinutes($lead->channel_code) : $this->settings->responseMinutes($lead->channel_code);
        $due = $started->copy()->addMinutes($minutes);

        return [
            'stage' => $dispatch ? 'despacho' : 'respuesta',
            'started_at' => $started->toIso8601String(),
            'due_at' => $due->toIso8601String(),
            'minutes' => $minutes,
            'late' => $now->gte($due),
            'escalated' => ! $dispatch && $now->gte($started->copy()->addMinutes($minutes * 2)),
        ];
    }

    public function medians(User $viewer, int $days): array
    {
        $since = Carbon::now()->subDays($days);
        $response = 'greatest(0, extract(epoch from (l.first_contact_at - l.assigned_at)) / 60)';
        $dispatch = 'greatest(0, extract(epoch from (l.assigned_at - l.created_at)) / 60)';
        $answered = fn (): Builder => $this->scope($viewer, $since)->whereNotNull('l.first_contact_at')->whereNotNull('l.assigned_at')->whereNotNull('l.owner_id');
        $median = fn (string $expression): string => "round((percentile_cont(0.5) within group (order by {$expression}))::numeric, 1) as median_minutes, count(*) as total";
        $overall = $answered()->selectRaw($median($response))->first();
        $taken = $this->scope($viewer, $since)->whereNotNull('l.assigned_at')->selectRaw($median($dispatch))->first();
        $advisors = $answered()->join('iam_users as u', 'u.id', '=', 'l.owner_id')->groupBy('l.owner_id', 'u.name', 'u.avatar_color')
            ->selectRaw('l.owner_id, u.name, u.avatar_color, '.$median($response))->orderBy('median_minutes')->get();
        $channels = $answered()->groupBy('l.channel_code')->selectRaw('l.channel_code, '.$median($response))->orderBy('median_minutes')->get();

        return [
            'days' => $days,
            'periods' => self::PERIODS,
            'response' => self::figure($overall),
            'dispatch' => self::figure($taken),
            'by_advisor' => $advisors->map(fn (object $row): array => ['id' => $row->owner_id, 'name' => $row->name, 'color' => $row->avatar_color, ...self::figure($row)])->values()->all(),
            'by_channel' => $channels->map(fn (object $row): array => ['code' => $row->channel_code, 'label' => $this->catalog->label('lead_channel', $row->channel_code), ...self::figure($row)])->values()->all(),
        ];
    }

    private function scope(User $viewer, Carbon $since): Builder
    {
        $query = DB::table('crm_leads as l')->whereNull('l.deleted_at')->where('l.created_at', '>=', $since)->whereNotIn('l.status', ['duplicado']);

        return Portfolio::ownOnly($viewer) ? $query->where('l.owner_id', $viewer->getKey()) : $query;
    }

    private static function figure(?object $row): array
    {
        $total = (int) ($row->total ?? 0);

        return ['median_minutes' => $total > 0 && $row->median_minutes !== null ? (float) $row->median_minutes : null, 'count' => $total];
    }
}
