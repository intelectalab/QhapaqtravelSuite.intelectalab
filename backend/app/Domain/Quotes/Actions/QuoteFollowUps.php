<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Actions;

use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Crm\Actions\ActivityWorkflow;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Domain\Integrations\Support\AgencyIntegrations;
use App\Domain\Quotes\Models\Quote;
use App\Domain\Quotes\Support\FollowUpSettings;
use App\Domain\Quotes\Support\QuoteFollowUpKinds as Kinds;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Mail\QueuedMail;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Time\BusinessHours;
use App\Jobs\SendCampaign;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

final class QuoteFollowUps
{
    public const WAITING = ['enviada', 'vista'];

    public const OPEN = ['activa', 'pausada'];

    private const CLOSED_BY_STATUS = ['aprobada' => 'aprobada', 'convertida' => 'aprobada', 'rechazada' => 'rechazada', 'vencida' => 'vencida', 'cancelada' => 'rechazada', 'borrador' => 'nueva_version', 'negociacion' => 'respuesta'];

    private const CHANNELS = ['email' => 'Correo', 'whatsapp' => 'WhatsApp'];

    public function __construct(
        private readonly FollowUpSettings $settings,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly BusinessHours $hours,
        private readonly AgencyIntegrations $integrations,
        private readonly AgencyMailbox $mailbox,
    ) {}

    public function start(Quote $quote): void
    {
        $config = $this->settings->read();

        if (! $config['enabled']) {
            return;
        }

        $existing = DB::table('quote_follow_ups')->where('quote_id', $quote->id)->lockForUpdate()->first(['id', 'status']);
        $now = Carbon::now();
        $next = $now->copy()->addDays($config['first_days']);
        $values = [
            'status' => $existing?->status === 'pausada' ? 'pausada' : 'activa',
            'started_at' => $now,
            'steps_done' => 0,
            'next_at' => $next,
            'stop_reason' => null,
            'stop_detail' => null,
            'stopped_at' => null,
            'stopped_by' => null,
            'updated_at' => $now,
        ];

        if ($existing === null) {
            DB::table('quote_follow_ups')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->context->idOrFail(), 'quote_id' => $quote->id, ...$values]);
        } else {
            DB::table('quote_follow_ups')->where('id', $existing->id)->update([...$values, 'lock_version' => DB::raw('lock_version + 1')]);
        }

        $this->audit->log('Cotización', (string) $quote->code, 'seguimiento_programado', $existing?->status, ($values['status'] === 'pausada' ? 'En pausa · ' : '').'Primer paso el '.$next->copy()->setTimezone($this->context->timezone())->format('d/m/Y'));
    }

    public function show(string $code, User $viewer): array
    {
        $quote = $this->quote($code, $viewer);
        $config = $this->settings->read();
        $row = DB::table('quote_follow_ups as f')->leftJoin('iam_users as s', 's.id', '=', 'f.stopped_by')->leftJoin('iam_users as p', 'p.id', '=', 'f.paused_by')
            ->where('f.quote_id', $quote->id)->first(['f.*', 's.name as stopped_by_name', 'p.name as paused_by_name']);
        $steps = $row === null ? [] : DB::table('quote_follow_up_steps as st')->leftJoin('crm_activities as a', 'a.id', '=', 'st.activity_id')
            ->where('st.follow_up_id', $row->id)->orderByDesc('st.executed_at')->limit(20)
            ->get(['st.step_no', 'st.kind', 'st.purpose', 'st.client_channel', 'st.client_status', 'st.client_detail', 'st.executed_at', 'a.code as activity_code', 'a.subject as activity_subject', 'a.status as activity_status'])->all();
        $kind = Kinds::of($quote->viewed_at !== null);
        $status = $row->status ?? ($config['enabled'] ? 'sin_iniciar' : 'apagada');
        $manage = $viewer->can('quotes.send');

        return [
            'quote' => (string) $quote->code,
            'enabled' => $config['enabled'],
            'status' => $status,
            'status_label' => Kinds::STATUSES[$status] ?? ($status === 'apagada' ? 'Apagada en la agencia' : 'Sin iniciar'),
            'situation' => ['kind' => $kind, 'label' => Kinds::KINDS[$kind]['label']],
            'started_at' => $row->started_at ?? null,
            'next_at' => $row !== null && in_array($row->status, self::OPEN, true) ? $row->next_at : null,
            'steps_done' => (int) ($row->steps_done ?? 0),
            'max_steps' => $config['max_steps'],
            'plan' => $row !== null && $row->status === 'activa' && $row->next_at !== null ? $this->plan(Carbon::parse($row->next_at), (int) $row->steps_done, $config) : [],
            'stop' => $row !== null && $row->stop_reason !== null ? ['reason' => $row->stop_reason, 'label' => Kinds::STOP_REASONS[$row->stop_reason] ?? $row->stop_reason, 'detail' => $row->stop_detail, 'at' => $row->stopped_at, 'by' => $row->stopped_by_name] : null,
            'paused' => $row !== null && $row->status === 'pausada' ? ['at' => $row->paused_at, 'by' => $row->paused_by_name] : null,
            'client_reminders' => $config['client_reminders'],
            'purpose' => Kinds::PURPOSE_LABEL,
            'lock_version' => (int) ($row->lock_version ?? 0),
            'steps' => array_map(fn (object $step): array => [
                'step_no' => (int) $step->step_no,
                'kind' => $step->kind,
                'kind_label' => Kinds::KINDS[$step->kind]['label'] ?? $step->kind,
                'purpose' => $step->purpose,
                'activity' => $step->activity_code === null ? null : ['code' => $step->activity_code, 'subject' => $step->activity_subject, 'status' => $step->activity_status],
                'client_channel' => $step->client_channel,
                'client_channel_label' => $step->client_channel === null ? null : self::CHANNELS[$step->client_channel],
                'client_status' => $step->client_status,
                'client_status_label' => Kinds::CLIENT_STATUSES[$step->client_status] ?? $step->client_status,
                'client_detail' => $step->client_detail,
                'executed_at' => $step->executed_at,
            ], $steps),
            'can' => [
                'pause' => $manage && $status === 'activa',
                'resume' => $manage && $status === 'pausada',
                'stop' => $manage && in_array($status, self::OPEN, true),
            ],
        ];
    }

    public function pause(string $code, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($code, $note, $actor): void {
            [$quote, $row] = $this->open($code, $actor, ['activa'], 'Solo se pausa una cadencia activa.');
            DB::table('quote_follow_ups')->where('id', $row->id)->update(['status' => 'pausada', 'paused_at' => now(), 'paused_by' => $actor->getKey(), 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            $this->audit->log('Cotización', (string) $quote->code, 'seguimiento_pausado', 'activa', trim('pausada '.(string) $note), actor: $actor);
        });
    }

    public function resume(string $code, User $actor): void
    {
        DB::transaction(function () use ($code, $actor): void {
            [$quote, $row] = $this->open($code, $actor, ['pausada'], 'Solo se reanuda una cadencia en pausa.');
            $next = $row->next_at === null || Carbon::parse($row->next_at)->isPast() ? Carbon::now() : Carbon::parse($row->next_at);
            DB::table('quote_follow_ups')->where('id', $row->id)->update(['status' => 'activa', 'next_at' => $next, 'paused_at' => null, 'paused_by' => null, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
            $this->audit->log('Cotización', (string) $quote->code, 'seguimiento_reanudado', 'pausada', 'activa', actor: $actor);
        });
    }

    public function stop(string $code, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($code, $note, $actor): void {
            [$quote, $row] = $this->open($code, $actor, self::OPEN, 'La cadencia ya terminó.');
            $this->close($row->id, 'asesor', $note, $actor->getKey());
            $this->audit->log('Cotización', (string) $quote->code, 'seguimiento_detenido', (string) $row->status, trim(Kinds::STOP_REASONS['asesor'].($note ? " · {$note}" : '')), actor: $actor);
        });
    }

    public function run(): array
    {
        $result = ['steps' => 0, 'reminders' => 0, 'stopped' => 0, 'failed' => 0, 'waiting' => 0];
        $config = $this->settings->read();
        $rows = DB::table('quote_follow_ups as f')->join('quote_quotes as q', 'q.id', '=', 'f.quote_id')->whereIn('f.status', self::OPEN)->orderBy('f.next_at')
            ->get(['f.id', 'f.status', 'f.started_at', 'f.steps_done', 'f.next_at', 'q.id as quote_id', 'q.code', 'q.title', 'q.status as quote_status', 'q.deleted_at', 'q.valid_until', 'q.viewed_at', 'q.client_id', 'q.opportunity_id', 'q.owner_id']);

        foreach ($rows as $row) {
            $reason = $this->stopReason($row);

            if ($reason !== null) {
                DB::transaction(function () use ($row, $reason): void {
                    $this->close($row->id, $reason[0], $reason[1], null);
                    $this->audit->log('Cotización', (string) $row->code, 'seguimiento_detenido', (string) $row->status, Kinds::STOP_REASONS[$reason[0]].($reason[1] ? " · {$reason[1]}" : ''));
                });
                $result['stopped']++;

                continue;
            }

            if ($row->status !== 'activa' || ! $config['enabled'] || $row->next_at === null || Carbon::parse($row->next_at)->isFuture()) {
                continue;
            }

            if (! $this->hours->isOpen()) {
                $result['waiting']++;

                continue;
            }

            $step = DB::transaction(fn (): string => $this->step($row, $config));
            $result['steps']++;
            $result['reminders'] += $step === 'enviado' ? 1 : 0;
            $result['failed'] += $step === 'fallido' ? 1 : 0;
        }

        return $result;
    }

    private function step(object $row, array $config): string
    {
        $locked = DB::table('quote_follow_ups')->where('id', $row->id)->lockForUpdate()->first(['status', 'steps_done']);

        if ($locked === null || $locked->status !== 'activa' || (int) $locked->steps_done !== (int) $row->steps_done) {
            return 'omitido';
        }

        $kind = Kinds::of($row->viewed_at !== null);
        $meta = Kinds::KINDS[$kind];
        $number = (int) $row->steps_done + 1;
        $activityId = $this->activity($row, $meta, $number);
        [$channel, $status, $detail] = $config['client_reminders'] ? $this->remind($row, $kind, $config) : [null, 'apagado', null];
        $last = $number >= $config['max_steps'];

        DB::table('quote_follow_up_steps')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->context->idOrFail(),
            'follow_up_id' => $row->id,
            'quote_id' => $row->quote_id,
            'step_no' => $number,
            'kind' => $kind,
            'purpose' => Kinds::purpose($kind),
            'activity_id' => $activityId,
            'client_channel' => $channel,
            'client_status' => $status,
            'client_detail' => $detail === null ? null : mb_substr($detail, 0, 300),
            'executed_at' => now(),
        ]);
        DB::table('quote_follow_ups')->where('id', $row->id)->update([
            'steps_done' => $number,
            'status' => $last ? 'completada' : 'activa',
            'next_at' => $last ? null : Carbon::now()->addDays($config['repeat_days']),
            'lock_version' => DB::raw('lock_version + 1'),
            'updated_at' => now(),
        ]);
        $this->audit->log('Cotización', (string) $row->code, 'seguimiento_paso', null, "Paso {$number} · {$meta['label']} · ".($channel === null ? Kinds::CLIENT_STATUSES[$status] : Kinds::CLIENT_STATUSES[$status].' por '.self::CHANNELS[$channel]));

        return $status;
    }

    private function activity(object $row, array $meta, int $number): ?string
    {
        $owner = $row->owner_id === null ? null : User::query()->find($row->owner_id);

        if (! $owner instanceof User) {
            return null;
        }

        $previous = DB::table('quote_follow_up_steps')->where('follow_up_id', $row->id)->whereNotNull('activity_id')->orderByDesc('executed_at')->value('activity_id');
        $previous = $previous !== null && DB::table('crm_activities')->where('id', $previous)->exists() ? (string) $previous : null;
        $subject = str_replace(':code', (string) $row->code, $meta['activity_subject']);
        $code = app(ActivityWorkflow::class)->create([
            'type' => $meta['activity_type'],
            'subject' => mb_substr($subject, 0, 200),
            'description' => $meta['activity_detail']." Paso {$number} de la cadencia de seguimiento.",
            'related_type' => 'quote',
            'related_code' => (string) $row->code,
            'due_at' => Carbon::now($this->context->timezone())->addMinute()->toIso8601String(),
        ], $owner, $previous);
        $id = (string) DB::table('crm_activities')->where('code', $code)->value('id');
        app(StaffNotices::class)->toUser((string) $owner->getKey(), 'cotizacion.seguimiento', "{$row->code} · toca hacer seguimiento", $subject, 'quote', (string) $row->quote_id);

        return $id;
    }

    private function remind(object $row, string $kind, array $config): array
    {
        $meta = Kinds::KINDS[$kind];
        $client = $row->client_id === null ? null : DB::table('crm_clients')->where('id', $row->client_id)->first(['name', 'given_names', 'email', 'phone']);

        if ($client === null) {
            return [null, 'omitido', 'La cotización no tiene cliente.'];
        }

        [$channel, $address, $note] = $this->target($row, $client, (string) $config[$meta['channel_setting']]);

        if ($channel === null) {
            return [null, 'omitido', $note];
        }

        $owner = $row->owner_id === null ? '' : (string) DB::table('iam_users')->where('id', $row->owner_id)->value('name');
        $variables = [
            'nombre' => trim((string) ($client->given_names ?? '')) !== '' ? Str::before(trim((string) $client->given_names), ' ') : Str::before(trim((string) $client->name), ' '),
            'titulo' => (string) $row->title,
            'codigo' => (string) $row->code,
            'enlace' => (string) (app(QuoteAccessTokens::class)->state((string) $row->quote_id)['url'] ?? ''),
            'asesor' => $owner,
            'agencia' => (string) $this->context->tenant()->getAttribute('commercial_name'),
        ];
        $body = SendCampaign::render((string) $config[$meta['setting']], $variables);
        $subject = str_replace(':title', (string) $row->title, $meta['subject']);

        if ($channel === 'email') {
            app(QueuedMail::class)->sendAsAgency($address, (string) $client->name, mb_substr($subject, 0, 200), $body);

            return ['email', 'enviado', trim(($note ?? '').' '.($this->mailbox->connection() === null ? 'Salió desde la cuenta de la plataforma con el nombre de tu agencia, porque aún no conectas su correo.' : '')) ?: null];
        }

        try {
            $sent = app(MessagingChannel::class)->send(new OutboundMessage('whatsapp', $address, $subject, $body, $meta['template'], $variables));
        } catch (Throwable $e) {
            report($e);

            return ['whatsapp', 'fallido', 'WhatsApp no respondió.'];
        }

        return $sent->ok ? ['whatsapp', 'enviado', $note] : ['whatsapp', 'fallido', Str::limit((string) ($sent->message ?? 'WhatsApp rechazó el mensaje.'), 250, '')];
    }

    private function target(object $row, object $client, string $setting): array
    {
        $original = DB::table('quote_sends')->where('quote_id', $row->quote_id)->whereIn('channel', ['Email', 'WhatsApp'])->orderByDesc('created_at')->value('channel');
        $original = $original === null ? null : mb_strtolower((string) $original);
        $preferred = match ($setting) {
            'otro' => $original === 'email' ? 'whatsapp' : 'email',
            'mismo' => $original ?? 'email',
            default => $setting,
        };
        $candidates = array_values(array_unique([$preferred, $preferred === 'email' ? 'whatsapp' : 'email']));
        $missing = [];

        foreach ($candidates as $channel) {
            $address = $this->address($row, $client, $channel);
            $usable = $channel === 'email' || $this->integrations->usable('whatsapp');

            if ($address !== null && $usable) {
                $note = $channel === $preferred ? null : 'No se pudo usar '.self::CHANNELS[$preferred].': '.$missing[$preferred].'.';

                return [$channel, $address, $note];
            }

            $missing[$channel] = $address === null ? ($channel === 'email' ? 'el cliente no tiene correo' : 'el cliente no tiene celular') : 'WhatsApp no está conectado';
        }

        return [null, null, 'No se envió: '.implode(' y ', $missing).'.'];
    }

    private function address(object $row, object $client, string $channel): ?string
    {
        $sent = DB::table('quote_sends')->where('quote_id', $row->quote_id)->where('channel', $channel === 'email' ? 'Email' : 'WhatsApp')->orderByDesc('created_at')->value('recipient');
        $value = trim((string) ($sent ?? ($channel === 'email' ? $client->email : $client->phone)));

        return $value === '' ? null : $value;
    }

    private function stopReason(object $row): ?array
    {
        if ($row->deleted_at !== null) {
            return ['eliminada', null];
        }

        if (! in_array($row->quote_status, self::WAITING, true)) {
            $reason = self::CLOSED_BY_STATUS[$row->quote_status] ?? 'respuesta';

            return [$reason, $row->quote_status === 'negociacion' ? 'Se registró una negociación con el cliente.' : null];
        }

        if ($row->valid_until !== null && (string) $row->valid_until < Carbon::now($this->context->timezone())->toDateString()) {
            return ['vencida', null];
        }

        $since = Carbon::parse($row->started_at);

        if ($row->client_id !== null) {
            $reply = DB::table('collab_messages as m')->join('collab_conversations as c', 'c.id', '=', 'm.conversation_id')
                ->where('c.client_id', $row->client_id)->where('m.direction', 'in')->where('m.sent_at', '>', $since)
                ->orderBy('m.sent_at')->first(['m.channel', 'm.sent_at', 'c.code']);

            if ($reply !== null) {
                return ['respuesta', 'Escribió por '.(self::CHANNELS[$reply->channel] ?? $reply->channel).' el '.Carbon::parse($reply->sent_at)->setTimezone($this->context->timezone())->format('d/m/Y H:i')." ({$reply->code})."];
            }
        }

        $activity = DB::table('crm_activities as a')
            ->where(function ($query) use ($row): void {
                $query->where(fn ($q) => $q->where('a.related_type', 'quote')->where('a.related_id', $row->quote_id));

                if ($row->client_id !== null) {
                    $query->orWhere(fn ($q) => $q->where('a.related_type', 'client')->where('a.related_id', $row->client_id));
                }

                if ($row->opportunity_id !== null) {
                    $query->orWhere(fn ($q) => $q->where('a.related_type', 'opportunity')->where('a.related_id', $row->opportunity_id));
                }
            })
            ->where(fn ($query) => $query->where('a.created_at', '>', $since)->orWhere('a.completed_at', '>', $since))
            ->whereNotExists(fn ($query) => $query->from('quote_follow_up_steps as s')->whereColumn('s.activity_id', 'a.id'))
            ->orderBy('a.created_at')->first(['a.code', 'a.subject']);

        return $activity === null ? null : ['actividad', mb_substr("{$activity->code} · {$activity->subject}", 0, 300)];
    }

    private function close(string $id, string $reason, ?string $detail, ?string $by): void
    {
        DB::table('quote_follow_ups')->where('id', $id)->update([
            'status' => 'detenida',
            'next_at' => null,
            'stop_reason' => $reason,
            'stop_detail' => $detail === null ? null : mb_substr($detail, 0, 300),
            'stopped_at' => now(),
            'stopped_by' => $by,
            'paused_at' => null,
            'paused_by' => null,
            'lock_version' => DB::raw('lock_version + 1'),
            'updated_at' => now(),
        ]);
    }

    private function plan(Carbon $next, int $done, array $config): array
    {
        $timezone = $this->context->timezone();
        $plan = [];

        for ($number = $done + 1, $at = $next->copy(); $number <= $config['max_steps']; $number++, $at = $at->copy()->addDays($config['repeat_days'])) {
            $plan[] = ['step_no' => $number, 'at' => $at->copy()->setTimezone($timezone)->toIso8601String()];
        }

        return $plan;
    }

    private function open(string $code, User $actor, array $statuses, string $message): array
    {
        $quote = $this->quote($code, $actor);
        $row = DB::table('quote_follow_ups')->where('quote_id', $quote->id)->lockForUpdate()->first(['id', 'status', 'next_at']);

        if ($row === null || ! in_array($row->status, $statuses, true)) {
            throw ApiException::conflict('QTE-FU-01', $row === null ? 'Esta cotización no tiene una cadencia de seguimiento.' : $message)->withHelp('cotizaciones', 'seguimiento despues de enviarla');
        }

        return [$quote, $row];
    }

    private function quote(string $code, User $actor): Quote
    {
        $quote = Quote::query()->where(preg_match('/^[0-9a-f-]{36}$/i', $code) === 1 ? 'id' : 'code', $code)->first() ?? throw ApiException::notFound('La cotización no existe.');
        Gate::forUser($actor)->authorize('view', $quote);

        return $quote;
    }
}
