<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LeadIntent
{
    public const SIGNALS = [
        'travel' => 'Cercanía del viaje',
        'group' => 'Tamaño del grupo',
        'returning' => 'Ya es cliente',
        'ticket' => 'Ticket del destino',
        'source' => 'Fuente que convierte',
    ];

    public const WEIGHTS = ['travel' => 30, 'group' => 20, 'returning' => 20, 'ticket' => 15, 'source' => 15];

    public const MAX_WEIGHT = 50;

    public const STRONG_SOURCES = ['referido', 'llamada_entrante'];

    private const TRAVEL_STEPS = [30 => 1.0, 60 => 0.7, 120 => 0.4, 240 => 0.15];

    private const GROUP_STEPS = [8 => 1.0, 5 => 0.7, 3 => 0.45, 2 => 0.25];

    private const TICKET_STEPS = ['1.5' => 1.0, '1' => 0.6, '0.6' => 0.3];

    private const TICKET_DAYS = 730;

    private ?array $clients = null;

    private ?array $tickets = null;

    public function __construct(private readonly LeadSettings $settings, private readonly TenantContext $context) {}

    public static function quality(array $data): int
    {
        $score = 25
            + (! empty($data['email']) ? 8 : 0)
            + (! empty($data['phone']) ? 8 : 0)
            + (! empty($data['travel_date']) ? 10 : 0)
            + ((int) ($data['pax'] ?? 0) > 0 ? 5 : 0)
            + (! empty($data['company']) ? 4 : 0)
            + (in_array($data['source'] ?? $data['source_code'] ?? '', self::STRONG_SOURCES, true) ? 6 : 0);

        return min(70, $score);
    }

    public function of(object $lead): array
    {
        $weights = $this->settings->intentWeights();
        $signals = [
            $this->travel($lead, $weights['travel']),
            $this->group($lead, $weights['group']),
            $this->returning($lead, $weights['returning']),
            $this->ticket($lead, $weights['ticket']),
            $this->source($lead, $weights['source']),
        ];
        $score = min(100, array_sum(array_column($signals, 'points')));

        return ['score' => $score, 'level' => self::level($score), 'signals' => $signals];
    }

    public static function level(int $score): string
    {
        return match (true) {
            $score >= 60 => 'alta',
            $score >= 30 => 'media',
            default => 'baja',
        };
    }

    private function travel(object $lead, int $max): array
    {
        if (empty($lead->travel_date)) {
            return self::signal('travel', 0, $max, 'Sin fecha de viaje');
        }

        $today = Carbon::now($this->context->timezone())->startOfDay();
        $days = (int) $today->diffInDays(Carbon::parse((string) $lead->travel_date, $this->context->timezone())->startOfDay(), false);

        if ($days < 0) {
            return self::signal('travel', 0, $max, 'La fecha de viaje ya pasó');
        }

        $share = self::step(self::TRAVEL_STEPS, fn (int $limit) => $days <= $limit);
        $detail = match (true) {
            $days === 0 => 'Viaja hoy',
            $days === 1 => 'Viaja mañana',
            default => "Viaja en {$days} días",
        };

        return self::signal('travel', $share * $max, $max, $detail);
    }

    private function group(object $lead, int $max): array
    {
        $pax = (int) $lead->pax;

        if ($pax <= 0) {
            return self::signal('group', 0, $max, 'Sin número de pasajeros');
        }

        $share = self::step(self::GROUP_STEPS, fn (int $limit) => $pax >= $limit);

        return self::signal('group', $share * $max, $max, $pax === 1 ? '1 pasajero' : "{$pax} pasajeros");
    }

    private function returning(object $lead, int $max): array
    {
        $clients = $this->clients();
        $email = Str::lower(trim((string) ($lead->email ?? '')));
        $phone = LeadDuplicates::phoneNorm($lead->phone ?? null);
        $client = ($email !== '' ? ($clients['email'][$email] ?? null) : null) ?? ($phone ? ($clients['phone'][$phone] ?? null) : null);

        return $client === null
            ? self::signal('returning', 0, $max, 'No coincide con ningún cliente')
            : self::signal('returning', $max, $max, "Ya es cliente: {$client}");
    }

    private function ticket(object $lead, int $max): array
    {
        $destination = Str::lower(trim((string) ($lead->destination_label ?? '')));

        if ($destination === '') {
            return self::signal('ticket', 0, $max, 'Sin destino de interés');
        }

        $tickets = $this->tickets();
        $median = $tickets['by_destination'][$destination] ?? null;

        if ($median === null || $tickets['overall'] <= 0) {
            return self::signal('ticket', 0, $max, 'Sin ventas previas a ese destino');
        }

        $ratio = $median / $tickets['overall'];
        $share = 0.0;

        foreach (self::TICKET_STEPS as $limit => $value) {
            if ($ratio >= (float) $limit) {
                $share = $value;
                break;
            }
        }

        return self::signal('ticket', $share * $max, $max, 'Venta típica S/ '.number_format($median, 0, '.', ' ').' frente a S/ '.number_format($tickets['overall'], 0, '.', ' ').' de la agencia');
    }

    private function source(object $lead, int $max): array
    {
        $strong = in_array($lead->source_code ?? '', self::STRONG_SOURCES, true);

        return self::signal('source', $strong ? $max : 0, $max, $strong ? 'Referido o llamada entrante' : 'Fuente sin peso extra');
    }

    private static function step(array $steps, callable $matches): float
    {
        foreach ($steps as $limit => $share) {
            if ($matches($limit)) {
                return $share;
            }
        }

        return 0.0;
    }

    private static function signal(string $key, float|int $points, int $max, string $detail): array
    {
        return ['key' => $key, 'label' => self::SIGNALS[$key], 'points' => (int) round($points), 'max' => $max, 'detail' => $detail];
    }

    private function clients(): array
    {
        if ($this->clients !== null) {
            return $this->clients;
        }

        $rows = DB::table('crm_clients')->whereNull('deleted_at')->where(fn ($query) => $query->whereNotNull('email_norm')->orWhereNotNull('phone_norm'))->get(['code', 'name', 'email_norm', 'phone_norm']);
        $map = ['email' => [], 'phone' => []];

        foreach ($rows as $row) {
            $label = "{$row->name} ({$row->code})";

            if ($row->email_norm) {
                $map['email'][(string) $row->email_norm] ??= $label;
            }

            if ($row->phone_norm) {
                $map['phone'][(string) $row->phone_norm] ??= $label;
            }
        }

        return $this->clients = $map;
    }

    private function tickets(): array
    {
        if ($this->tickets !== null) {
            return $this->tickets;
        }

        $fx = app(OpportunityDirectory::class)->fx();
        $rows = DB::table('crm_opportunities')->whereNull('deleted_at')->where('stage', 'ganada')->whereNotNull('destination_label')
            ->whereRaw('coalesce(closed_at, updated_at) >= ?', [now()->subDays(self::TICKET_DAYS)])->get(['destination_label', 'amount', 'currency']);
        $amounts = $rows->map(fn (object $row): array => [
            'destination' => Str::lower(trim((string) $row->destination_label)),
            'pen' => $row->currency === 'USD' ? (float) $row->amount * $fx : (float) $row->amount,
        ])->filter(fn (array $row): bool => $row['pen'] > 0);

        return $this->tickets = [
            'overall' => self::median($amounts->pluck('pen')->all()),
            'by_destination' => $amounts->groupBy('destination')->map(fn ($group): float => self::median($group->pluck('pen')->all()))->all(),
        ];
    }

    private static function median(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 0 ? ($values[$middle - 1] + $values[$middle]) / 2 : (float) $values[$middle];
    }
}
