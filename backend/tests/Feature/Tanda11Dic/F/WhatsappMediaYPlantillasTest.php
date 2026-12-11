<?php

use App\Domain\Inbox\Actions\InboundMessages;
use App\Domain\Inbox\Support\InboundPayloads;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Inbox\Support\TeamWhatsappTemplates;
use App\Domain\Integrations\Adapters\MetaWhatsappChannel;
use App\Domain\Integrations\Adapters\MetaWhatsappMedia;
use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Contracts\WhatsappMedia;
use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Integrations\Fake\FakeMalwareScanner;
use App\Domain\Integrations\Fake\FakeMessagingChannel;
use App\Domain\Integrations\Fake\FakeWhatsappMedia;
use App\Domain\Platform\Support\IntegrationSecrets;
use App\Jobs\SendNotificationWhatsapp;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function tfConversation(): object
{
    return withinTenant(tenantA(), function (): object {
        $conversation = DB::table('collab_conversations')->where('channel', 'whatsapp')->orderBy('code')->first();
        DB::table('collab_conversations')->where('id', $conversation->id)->update(['last_inbound_at' => now(), 'contact_phone' => '+51987654321']);

        return $conversation;
    });
}

function tfAccount(): string
{
    return (string) withinTenant(tenantA(), fn () => DB::table('collab_channel_accounts')->where('channel', 'whatsapp')->orderBy('created_at')->value('id'));
}

function tfMetaSender(): array
{
    return ['account_id' => 'cuenta', 'phone_number_id' => '1098765432', 'access_token' => 'EAAG-token-de-prueba-largo', 'mode' => 'plataforma'];
}

it('responder por WhatsApp con un adjunto sube el archivo a Meta y lo envía con el texto como pie', function () {
    Storage::fake((string) config('filesystems.default'));
    $channel = new FakeMessagingChannel;
    $media = new FakeWhatsappMedia;
    app()->instance(MessagingChannel::class, $channel);
    app()->instance(WhatsappMedia::class, $media);
    actingAsSeed('U01');
    $conversation = tfConversation();
    $pdf = "%PDF-1.4\n%itinerario\n";

    $upload = $this->post('/api/v1/inbox/attachments', ['file' => UploadedFile::fake()->createWithContent('itinerario.pdf', $pdf)], ['Accept' => 'application/json'])->assertCreated()->json('data.upload_id');
    $this->postJson("/api/v1/inbox/conversations/{$conversation->code}/messages", ['body' => 'Te envío tu itinerario.', 'attachments' => [$upload]], critical())->assertCreated();

    $message = withinTenant(tenantA(), fn () => DB::table('collab_messages')->where('conversation_id', $conversation->id)->where('direction', 'out')->orderByDesc('sent_at')->first());
    expect($message->delivery_status)->toBe('enviado')
        ->and($media->uploaded)->toHaveCount(1)
        ->and($media->uploaded[0]['mime'])->toBe('application/pdf')
        ->and($media->uploaded[0]['size'])->toBe(strlen($pdf))
        ->and($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]->media['type'])->toBe('document')
        ->and($channel->sent[0]->media['caption'])->toBe('Te envío tu itinerario.')
        ->and($channel->sent[0]->media['filename'])->toBe('itinerario.pdf')
        ->and($message->external_message_id)->toStartWith('FAKE-MSG-');
});

it('el conector de Meta sube el medio y manda la imagen con su pie de foto', function () {
    Http::fake([
        'graph.facebook.com/*/media' => Http::response(['id' => '4490709327384033']),
        'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.IMAGEN']]]),
    ]);
    withinTenant(tenantA(), fn () => DB::table('collab_conversations')->where('channel', 'whatsapp')->orderBy('code')->limit(1)->update(['contact_phone' => '+51911222333', 'last_inbound_at' => now()]));

    $uploaded = app(MetaWhatsappMedia::class)->upload(tfMetaSender(), 'contenido-de-la-foto', 'image/jpeg', 'foto.jpg');
    $sent = withinTenant(tenantA(), fn () => app(MetaWhatsappChannel::class)->send(new OutboundMessage('whatsapp', '51911222333', null, null, null, [], 'es', tfMetaSender(), null, ['type' => 'image', 'id' => $uploaded->externalId, 'caption' => 'Tu hotel en Cusco'])));

    expect($uploaded->externalId)->toBe('4490709327384033')->and($sent->externalId)->toBe('wamid.IMAGEN');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/1098765432/media') && $request->isMultipart());
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/1098765432/messages') && $request['type'] === 'image' && $request['image'] === ['id' => '4490709327384033', 'caption' => 'Tu hotel en Cusco']);
});

it('el conector de Meta descarga el medio del cliente y comprueba su huella', function () {
    $audio = 'OggS-nota-de-voz';
    Http::fake([
        'graph.facebook.com/*/1188000555' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1188000555', 'mime_type' => 'audio/ogg; codecs=opus', 'sha256' => hash('sha256', $audio), 'file_size' => strlen($audio), 'id' => '1188000555']),
        'lookaside.fbsbx.com/*' => Http::response($audio, 200, ['Content-Type' => 'audio/ogg']),
    ]);

    $result = app(MetaWhatsappMedia::class)->download(tfMetaSender(), '1188000555');

    expect($result->ok)->toBeTrue()
        ->and(base64_decode((string) $result->payload['contents']))->toBe($audio)
        ->and($result->payload['mime'])->toBe('audio/ogg; codecs=opus');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://lookaside.fbsbx.com') && $request->hasHeader('Authorization', 'Bearer EAAG-token-de-prueba-largo'));
});

it('la foto, el audio y el documento del cliente se descargan, pasan el antivirus y quedan cifrados como adjuntos', function () {
    Storage::fake((string) config('filesystems.default'));
    $media = new FakeWhatsappMedia;
    $media->files = [
        'MEDIA-FOTO' => ['contents' => 'jpeg-de-la-foto-del-pasaporte', 'mime' => 'image/jpeg'],
        'MEDIA-AUDIO' => ['contents' => 'OggS-audio-del-cliente', 'mime' => 'audio/ogg; codecs=opus'],
        'MEDIA-VIRUS' => ['contents' => 'documento '.FakeMalwareScanner::marker(), 'mime' => 'application/pdf'],
    ];
    app()->instance(WhatsappMedia::class, $media);
    $parsed = app(InboundPayloads::class)->whatsapp(['entry' => [['changes' => [['field' => 'messages', 'value' => [
        'metadata' => ['phone_number_id' => '1098765432'],
        'contacts' => [['wa_id' => '51955444333', 'profile' => ['name' => 'Lucía Paredes']]],
        'messages' => [
            ['from' => '51955444333', 'id' => 'wamid.F1', 'timestamp' => (string) now()->timestamp, 'type' => 'image', 'image' => ['id' => 'MEDIA-FOTO', 'mime_type' => 'image/jpeg', 'caption' => 'Mi pasaporte']],
            ['from' => '51955444333', 'id' => 'wamid.F2', 'timestamp' => (string) now()->timestamp, 'type' => 'audio', 'audio' => ['id' => 'MEDIA-AUDIO', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]],
            ['from' => '51955444333', 'id' => 'wamid.F3', 'timestamp' => (string) now()->timestamp, 'type' => 'document', 'document' => ['id' => 'MEDIA-VIRUS', 'mime_type' => 'application/pdf', 'filename' => 'contrato.pdf']],
        ],
    ]]]]]])['1098765432'];

    expect($parsed[0]['media'][0])->toMatchArray(['id' => 'MEDIA-FOTO', 'mime' => 'image/jpeg', 'file_name' => 'foto-del-cliente.jpeg'])
        ->and($parsed[2]['media'][0]['file_name'])->toBe('contrato.pdf');

    $account = tfAccount();
    $code = withinTenant(tenantA(), function () use ($parsed, $account): string {
        $code = '';
        foreach ($parsed as $message) {
            $code = app(InboundMessages::class)->receive('whatsapp', $account, $message)['conversation'];
        }

        return $code;
    });

    $rows = withinTenant(tenantA(), fn () => DB::table('collab_message_attachments as a')->join('collab_messages as m', 'm.id', '=', 'a.message_id')->join('collab_conversations as c', 'c.id', '=', 'm.conversation_id')
        ->where('c.code', $code)->get(['a.mime', 'a.storage_path', 'a.file_name', 'a.scan_status']));
    $notes = withinTenant(tenantA(), fn () => DB::table('collab_messages as m')->join('collab_conversations as c', 'c.id', '=', 'm.conversation_id')->where('c.code', $code)->where('m.direction', 'system')->pluck('m.body')->map(fn ($body) => MessageCipher::open($body)));
    $raw = (string) Storage::disk((string) config('filesystems.default'))->get((string) $rows->firstWhere('mime', 'image/jpeg')->storage_path);

    expect($rows->pluck('mime')->sort()->values()->all())->toBe(['audio/ogg', 'image/jpeg'])
        ->and($rows->pluck('scan_status')->unique()->all())->toBe(['limpio'])
        ->and($raw)->toStartWith(MessageCipher::FILE_PREFIX)
        ->and(MessageCipher::openFile($raw))->toBe('jpeg-de-la-foto-del-pasaporte')
        ->and($notes->implode(' '))->toContain('Bloqueamos el archivo contrato.pdf');
});

it('si Meta ya no tiene el medio queda una nota en la conversación para pedir que lo reenvíe', function () {
    Storage::fake((string) config('filesystems.default'));
    app()->instance(WhatsappMedia::class, new FakeWhatsappMedia);
    $account = tfAccount();

    $code = withinTenant(tenantA(), fn () => app(InboundMessages::class)->receive('whatsapp', $account, ['external_id' => 'wamid.F9-'.Str::random(6), 'thread_id' => '51944000111', 'contact_phone' => '51944000111', 'body' => 'Envió una imagen.', 'media' => [['id' => 'MEDIA-VENCIDO', 'mime' => 'image/png', 'file_name' => 'foto.png']]])['conversation']);

    $notes = withinTenant(tenantA(), fn () => DB::table('collab_messages as m')->join('collab_conversations as c', 'c.id', '=', 'm.conversation_id')->where('c.code', $code)->where('m.direction', 'system')->pluck('m.body')->map(fn ($body) => MessageCipher::open($body)));
    expect($notes->implode(' '))->toContain('No pudimos traer el archivo foto.png')->toContain('reenvíe');
});

it('POST /inbox/whatsapp-templates/team siembra las plantillas del equipo como borradores y la agencia las envía a revisión', function () {
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('collab_whatsapp_templates')->whereIn('name', TeamWhatsappTemplates::names())->delete());

    $data = $this->postJson('/api/v1/inbox/whatsapp-templates/team')->assertCreated()->json('data');
    $team = collect($data['templates'])->whereIn('name', TeamWhatsappTemplates::names());

    expect($data['added'])->toEqualCanonicalizing(TeamWhatsappTemplates::names())
        ->and($team)->toHaveCount(4)
        ->and($team->pluck('status')->unique()->all())->toBe(['borrador'])
        ->and($team->firstWhere('name', 'servicio_asignado')['variables'])->toBe(['agencia', 'mensaje']);

    expect($this->postJson('/api/v1/inbox/whatsapp-templates/team')->assertCreated()->json('data.added'))->toBe([]);

    $id = $team->firstWhere('name', 'incidencia_critica')['id'];
    $sent = $this->patchJson("/api/v1/inbox/whatsapp-templates/{$id}", ['action' => 'enviar'])->assertOk()->json('data');
    expect($sent['status'])->toBe('enviada')->and($sent['meta_template_id'])->not->toBeNull();
    expect($this->patchJson("/api/v1/inbox/whatsapp-templates/{$id}", ['action' => 'enviar']))->toBeApiError(409, 'WA-STATUS');
    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Plantilla WhatsApp')->where('action', 'enviar_revision')->exists()))->toBeTrue();
});

it('POST /inbox/whatsapp-templates/team exige el permiso de WhatsApp', function () {
    actingAsSeed('U05');

    expect($this->postJson('/api/v1/inbox/whatsapp-templates/team'))->toBeApiError(403);
});

function tfConnect(): void
{
    withinTenant(tenantA(), function (): void {
        DB::table('collab_channel_accounts')->where('id', tfAccount())->update(['status' => 'activo', 'phone_number_id' => '133344455566', 'connected_at' => now(), 'connection_mode' => 'plataforma', 'credentials_encrypted' => IntegrationSecrets::seal(['access_token' => 'SIMULADO-token-de-la-agencia'])]);
    });
}

it('fuera de las 24 horas y sin plantilla aprobada el aviso al equipo no se envía y queda el motivo', function () {
    tfConnect();
    $channel = new FakeMessagingChannel;
    app()->instance(MessagingChannel::class, $channel);
    $id = withinTenant(tenantA(), fn () => (string) DB::table('notif_messages')->insertGetId(['code' => null, 'event_code' => 'asignacion.creada', 'channel' => 'whatsapp', 'recipient_address' => '+00987111222', 'subject' => 'Servicio asignado', 'body_rendered' => 'Tienes un servicio asignado.', 'status' => 'pendiente']));

    withinTenant(tenantA(), fn () => app()->call([(new SendNotificationWhatsapp($id))->forTenant((string) tenantA()->getKey()), 'handle']));

    $row = withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('id', $id)->first());
    expect($row->status)->toBe('fallido')
        ->and($row->last_error)->toContain('servicio_asignado')->toContain('24 horas')
        ->and($channel->sent)->toBeEmpty();
});

it('con la plantilla del equipo aprobada el aviso sale como plantilla con la agencia y el mensaje', function () {
    tfConnect();
    $channel = new FakeMessagingChannel;
    app()->instance(MessagingChannel::class, $channel);
    $account = tfAccount();
    withinTenant(tenantA(), function () use ($account): void {
        app(TeamWhatsappTemplates::class)->ensure($account, null);
        DB::table('collab_whatsapp_templates')->where('channel_account_id', $account)->where('name', 'incidencia_critica')->update(['status' => 'aprobada']);
    });
    $id = withinTenant(tenantA(), fn () => (string) DB::table('notif_messages')->insertGetId(['event_code' => 'incidencia.critica', 'channel' => 'whatsapp', 'recipient_address' => '+00987111333', 'subject' => 'INC-1', 'body_rendered' => 'INC-1 · Pasajero extraviado.', 'status' => 'pendiente']));

    withinTenant(tenantA(), fn () => app()->call([(new SendNotificationWhatsapp($id))->forTenant((string) tenantA()->getKey()), 'handle']));

    expect($channel->sent)->toHaveCount(1)
        ->and($channel->sent[0]->templateCode)->toBe('incidencia_critica')
        ->and($channel->sent[0]->variables['mensaje'])->toBe('INC-1 · Pasajero extraviado.')
        ->and($channel->sent[0]->variables['agencia'])->not->toBe('');
});

it('al reasignar un servicio el guía que sale también recibe su WhatsApp', function () {
    Queue::fake();
    lockSeededBookings();
    tfConnect();
    actingAsSeed('U05');
    $busy = withinTenant(tenantA(), fn () => DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')
        ->where('o.code', 'OP-2026-0413')->where('a.service_date', '2026-10-02')->where('a.service_time', '07:30:00')->first(['a.*']));
    $first = idOf('ops_guides', 'G01');
    withinTenant(tenantA(), fn () => DB::table('ops_guides')->where('id', $first)->update(['phone' => '987 444 555']));
    $version = fn () => (int) rowOf('ops_assignments', $busy->id, column: 'id')->lock_version;

    $this->postJson("/api/v1/ops/assignments/{$busy->id}/release", [], critical($version()))->assertOk();
    $this->putJson("/api/v1/ops/assignments/{$busy->id}/resources", ['guide_id' => $first, 'ack_warnings' => true], critical($version()))->assertOk();
    $this->putJson("/api/v1/ops/assignments/{$busy->id}/resources", ['guide_id' => idOf('ops_guides', 'G02'), 'ack_warnings' => true], critical($version()))->assertOk();

    $row = withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', 'asignacion.reasignada')->where('source_id', $busy->id)->where('channel', 'whatsapp')->first());
    expect($row)->not->toBeNull()
        ->and($row->recipient_address)->toBe('+51987444555')
        ->and($row->status)->toBe('pendiente')
        ->and($row->body_rendered)->toContain('ya no está a tu cargo');
});
