<?php

declare(strict_types=1);

namespace App\Domain\Site\Actions;

use App\Domain\Crm\Support\CodeSequence;
use App\Domain\Inbox\Support\InboxNotices;
use App\Domain\Inbox\Support\InboxResponseTimes;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Marketing\Support\Attribution;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Time\BusinessHours;
use App\Domain\Site\Support\SiteLocale;
use App\Domain\Tracking\Support\SiteConversions;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class WebChat
{
    private const AUTO_REPLY = [
        'es' => 'Hola, gracias por escribirnos. Un asesor te responderá en breve por este chat; si ya cerraste la ventana, te contestaremos por correo o WhatsApp.',
        'en' => 'Hi, thanks for reaching out. An advisor will reply shortly in this chat; if you have already closed the window, we will answer by email or WhatsApp.',
    ];

    private const AUTO_REPLY_CLOSED = [
        'es' => 'Hola, gracias por escribirnos. Ahora estamos fuera de horario (atendemos %s). Un asesor te responderá %s por este chat; si ya cerraste la ventana, te contestaremos por correo o WhatsApp.',
        'en' => 'Hi, thanks for reaching out. We are currently closed (our hours: %s). An advisor will reply %s in this chat; if you have already closed the window, we will answer by email or WhatsApp.',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly CodeSequence $codes,
        private readonly AuditLogger $audit,
    ) {}

    public function open(array $data, string $locale = SiteLocale::BASE): array
    {
        $now = Carbon::now($this->context->timezone());
        $email = isset($data['email']) ? Str::lower(trim((string) $data['email'])) : null;
        $client = $email ? DB::table('crm_clients')->whereNull('deleted_at')->where('email_norm', $email)->value('id') : null;
        $code = $this->codes->next('collab_conversations', 'CNV-');
        $id = (string) Str::uuid7();

        DB::table('collab_conversations')->insert([
            'id' => $id,
            'tenant_id' => $this->context->idOrFail(),
            'code' => $code,
            'channel' => 'webchat',
            'contact_name' => trim((string) $data['name']),
            'contact_email' => $email,
            'contact_phone' => $data['whatsapp'] ?? null,
            'subject' => MessageCipher::sealLabel(Str::limit('Chat web: '.trim((string) $data['message']), 195)),
            'status' => 'abierta',
            'priority' => 'media',
            'tags' => '{Web,Chat}',
            'client_id' => $client,
            'first_response_due_at' => app(InboxResponseTimes::class)->dueFor('webchat', $now),
            'last_inbound_at' => $now,
            'last_message_at' => $now,
            'unread_count' => 1,
            'attribution' => Attribution::encode(Attribution::fromInput($data)),
        ]);
        $this->message($id, 'in', trim((string) $data['message']), $now);
        $this->message($id, 'system', $this->autoReply($now, $locale), $now->copy()->addSecond());
        $this->audit->log('Conversación', $code, 'crear', after: 'webchat');

        app(InboxNotices::class)->created($id);
        app(SiteConversions::class)->contact('chat_web', $id, $email);

        return ['session' => $code, 'token' => self::token($id), 'messages' => $this->visible($id)];
    }

    public function send(string $session, ?string $token, string $body): array
    {
        $conversation = $this->authorize($session, $token);
        $now = Carbon::now($this->context->timezone());
        $last = DB::table('collab_messages')->where('conversation_id', $conversation->id)->max('sent_at');
        $now = $last !== null && Carbon::parse($last)->greaterThanOrEqualTo($now) ? Carbon::parse($last)->addSecond() : $now;
        $this->message((string) $conversation->id, 'in', trim($body), $now);
        DB::table('collab_conversations')->where('id', $conversation->id)->update([
            'status' => 'abierta',
            'last_inbound_at' => $now,
            'last_message_at' => $now,
            'unread_count' => DB::raw('unread_count + 1'),
            'updated_at' => $now,
        ]);
        app(InboxNotices::class)->inbound((string) $conversation->id);

        return ['session' => $conversation->code, 'messages' => $this->visible((string) $conversation->id)];
    }

    public function show(string $session, ?string $token): array
    {
        $conversation = $this->authorize($session, $token);

        return ['session' => $conversation->code, 'messages' => $this->visible((string) $conversation->id)];
    }

    public function autoReply(CarbonInterface $at, string $locale = SiteLocale::BASE): string
    {
        $locale = in_array($locale, SiteLocale::LOCALES, true) ? $locale : SiteLocale::BASE;
        $hours = app(BusinessHours::class);

        if ($hours->isOpen($at)) {
            return self::AUTO_REPLY[$locale];
        }

        $local = CarbonImmutable::instance($at)->setTimezone($hours->timezone());
        $next = $hours->nextOpen($at)->locale($locale);
        $time = $next->format('H:i');
        $when = $locale === 'en'
            ? match (true) {
                $next->isSameDay($local) => "today at {$time}",
                $next->isSameDay($local->addDay()) => "tomorrow at {$time}",
                default => 'on '.$next->isoFormat('dddd, MMMM D')." at {$time}",
            }
        : match (true) {
            $next->isSameDay($local) => "hoy a las {$time}",
            $next->isSameDay($local->addDay()) => "mañana a las {$time}",
            default => 'el '.$next->isoFormat('dddd D [de] MMMM')." a las {$time}",
        };

        return sprintf(self::AUTO_REPLY_CLOSED[$locale], $hours->summary($locale), $when);
    }

    public static function token(string $conversationId): string
    {
        return hash_hmac('sha256', 'webchat|'.$conversationId, (string) config('app.key'));
    }

    private function authorize(string $session, ?string $token): stdClass
    {
        $conversation = DB::table('collab_conversations')->where('code', $session)->where('channel', 'webchat')->first(['id', 'code']);

        if ($conversation === null || $token === null || ! hash_equals(self::token((string) $conversation->id), $token)) {
            throw ApiException::notFound('No encontramos esa conversación. Abre un chat nuevo.');
        }

        return $conversation;
    }

    private function message(string $conversationId, string $direction, string $body, Carbon $at): void
    {
        DB::table('collab_messages')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->context->idOrFail(),
            'conversation_id' => $conversationId,
            'channel' => 'webchat',
            'direction' => $direction,
            'body' => MessageCipher::seal($body),
            'sent_at' => $at,
        ]);
    }

    private function visible(string $conversationId): array
    {
        $items = [];

        foreach (DB::table('collab_messages as m')->leftJoin('iam_users as u', 'u.id', '=', 'm.author_user_id')->where('m.conversation_id', $conversationId)->whereIn('m.direction', ['in', 'out', 'system'])->orderBy('m.sent_at')->get(['m.direction', 'm.body', 'm.sent_at', 'u.name']) as $row) {
            $items[] = ['from' => ['in' => 'contacto', 'out' => 'asesor', 'system' => 'sistema'][$row->direction], 'author' => $row->direction === 'out' ? $row->name : null, 'body' => MessageCipher::open($row->body), 'at' => Carbon::parse($row->sent_at)->toIso8601String()];
        }

        return $items;
    }
}
