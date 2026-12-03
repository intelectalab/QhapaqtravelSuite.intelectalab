<?php

use App\Domain\Inbox\Actions\MailboxPolling;
use App\Domain\Inbox\Support\AgencyInbox;
use App\Domain\Integrations\Contracts\MailboxReader;
use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Jobs\PollAgencyMailbox;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class ImapFakeReader implements MailboxReader
{
    public array $calls = [];

    public ?string $problem = null;

    public ?string $failure = null;

    public function __construct(public array $messages = [], public int $uidValidity = 7001) {}

    public function problem(array $connection): ?string
    {
        $this->calls[] = ['problem', $connection['host'], $connection['username']];

        return $this->problem;
    }

    public function fetch(array $connection, int $afterUid, ?int $uidValidity, string $since, int $limit): array
    {
        $this->calls[] = ['fetch', $afterUid, $uidValidity, $since];

        if ($this->failure !== null) {
            throw new RuntimeException($this->failure);
        }

        $fresh = $uidValidity !== $this->uidValidity;

        return ['uidvalidity' => $this->uidValidity, 'messages' => array_values(array_filter($this->messages, fn (array $message) => $fresh || $message['uid'] > $afterUid))];
    }
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function imapMailConnected(string $provider = 'gmail'): void
{
    withinTenant(tenantA(), function () use ($provider) {
        $section = (array) json_decode((string) (DB::table('sys_settings')->where('section', 'notifications')->value('values') ?? '{}'), true);
        $section[AgencyMailbox::KEY] = ['provider' => $provider, 'address' => 'reservas@andes.pe', 'from_name' => 'Andes', 'host' => $provider === 'otro' ? 'mail.andes.pe' : null, 'port' => $provider === 'otro' ? 465 : null, 'encryption' => $provider === 'otro' ? 'ssl' : null, 'password' => Crypt::encryptString('clave-app-123'), 'verified_at' => now()->toIso8601String()];
        DB::table('sys_settings')->updateOrInsert(['section' => 'notifications'], ['values' => json_encode($section), 'updated_at' => now()]);
        DB::table('collab_channel_accounts')->where('channel', 'email')->delete();
    });
}

function imapReader(array $messages = []): ImapFakeReader
{
    $reader = new ImapFakeReader($messages);
    app()->instance(MailboxReader::class, $reader);

    return $reader;
}

function imapMessage(int $uid, string $from, string $subject, array $extra = []): array
{
    return ['uid' => $uid, 'message_id' => "<{$uid}.correo@cliente.pe>", 'from' => $from, 'to' => ['reservas@andes.pe'], 'subject' => $subject, 'text' => "Hola, consulta {$uid}", 'html' => null, 'in_reply_to' => null, 'references' => null, 'date' => now()->toIso8601String(), 'attachments' => [], ...$extra];
}

it('activa la lectura del buzón con el servidor IMAP del proveedor, prueba la conexión y crea el canal de correo de la bandeja', function () {
    imapMailConnected();
    $reader = imapReader();
    actingAsSeed('U01');

    $summary = $this->putJson('/api/v1/settings/incoming-mail', ['folder' => 'INBOX'], critical())->assertOk()->json('data');

    expect($summary)->toMatchArray(['status' => 'leyendo', 'address' => 'reservas@andes.pe', 'host' => 'imap.gmail.com', 'port' => 993, 'preset' => true])
        ->and($reader->calls[0])->toBe(['problem', 'imap.gmail.com', 'reservas@andes.pe'])
        ->and(withinTenant(tenantA(), fn () => DB::table('collab_channel_accounts')->where('channel', 'email')->value('mailbox')))->toBe('reservas@andes.pe')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Integración', 'entity_id' => 'correo-entrante', 'action' => 'conectar'])->exists()))->toBeTrue()
        ->and(json_encode($summary))->not->toContain('clave-app-123');

    $this->getJson('/api/v1/settings/incoming-mail')->assertOk()->assertJsonPath('data.status', 'leyendo');
});

it('sin correo conectado no se activa; con otro servidor pide host y puerto IMAP; si el servidor rechaza la clave lo explica', function () {
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', 'notifications')->update(['values' => '{}']));
    imapReader();
    expect($this->putJson('/api/v1/settings/incoming-mail', [], critical()))->toBeApiError(422, 'INB-IMAP-01');

    imapMailConnected('otro');
    expect($this->putJson('/api/v1/settings/incoming-mail', [], critical()))->toBeApiError(422)
        ->and($this->putJson('/api/v1/settings/incoming-mail', ['host' => 'mail.andes.pe', 'port' => 465, 'encryption' => 'ssl'], critical()))->toBeApiError(422);

    imapReader()->problem = 'El servidor rechazó el usuario o la clave de aplicación.';
    expect($this->putJson('/api/v1/settings/incoming-mail', ['host' => 'mail.andes.pe', 'port' => 993, 'encryption' => 'ssl'], critical()))->toBeApiError(422, 'INB-IMAP-03');

    actingAsSeed('U03');
    expect($this->putJson('/api/v1/settings/incoming-mail', [], critical()))->toBeApiError(403);
});

it('revisar el buzón crea conversaciones en la bandeja, agrupa las respuestas por referencias, ignora lo que envía la propia agencia y no duplica', function () {
    imapMailConnected();
    $reader = imapReader([
        imapMessage(11, 'Lucía Torres <lucia@cliente.pe>', 'Consulta por Machu Picchu'),
        imapMessage(12, 'Lucía Torres <lucia@cliente.pe>', 'Re: Consulta por Machu Picchu', ['references' => '<11.correo@cliente.pe>', 'in_reply_to' => '<11.correo@cliente.pe>']),
        imapMessage(13, 'Andes <reservas@andes.pe>', 'Copia enviada'),
    ]);
    actingAsSeed('U01');
    $this->putJson('/api/v1/settings/incoming-mail', [], critical())->assertOk();

    $synced = $this->postJson('/api/v1/settings/incoming-mail/sync', [], critical())->assertOk()->json('data');
    $conversations = withinTenant(tenantA(), fn () => DB::table('collab_conversations')->where('contact_email', 'lucia@cliente.pe')->get(['id', 'channel']));

    expect($synced['result'])->toMatchArray(['read' => 3, 'received' => 2, 'duplicates' => 0])
        ->and($synced['received_total'])->toBe(2)
        ->and($conversations)->toHaveCount(1)
        ->and($conversations[0]->channel)->toBe('email')
        ->and(withinTenant(tenantA(), fn () => DB::table('collab_messages')->where('conversation_id', $conversations[0]->id)->where('direction', 'in')->count()))->toBe(2);

    $again = $this->postJson('/api/v1/settings/incoming-mail/sync', [], critical())->assertOk()->json('data.result');
    expect($again['read'])->toBe(0)->and(end($reader->calls))->toBe(['fetch', 13, 7001, now('America/Lima')->subDays(2)->toDateString()]);

    $reader->uidValidity = 9000;
    $reset = $this->postJson('/api/v1/settings/incoming-mail/sync', [], critical())->assertOk()->json('data.result');
    expect($reset)->toMatchArray(['read' => 3, 'received' => 0, 'duplicates' => 2]);
});

it('si el buzón falla queda el error visible y la tarea programada lo reporta como advertencia', function () {
    imapMailConnected();
    $reader = imapReader();
    actingAsSeed('U01');
    $this->putJson('/api/v1/settings/incoming-mail', [], critical())->assertOk();
    $reader->failure = 'No se pudo conectar con imap.gmail.com.';

    $result = withinTenant(tenantA(), fn () => app(MailboxPolling::class)->poll());

    expect($result['error'])->toBe('No se pudo conectar con imap.gmail.com.')
        ->and($this->getJson('/api/v1/settings/incoming-mail')->json('data'))->toMatchArray(['status' => 'error', 'last_error' => 'No se pudo conectar con imap.gmail.com.'])
        ->and(PollAgencyMailbox::QUEUE)->toBe('integrations');
});

it('desconectar apaga la lectura y conserva el canal de la bandeja', function () {
    imapMailConnected();
    imapReader();
    actingAsSeed('U01');
    $this->putJson('/api/v1/settings/incoming-mail', [], critical())->assertOk();

    $this->deleteJson('/api/v1/settings/incoming-mail', [], critical())->assertOk()->assertJsonPath('data.status', 'apagado');
    expect($this->deleteJson('/api/v1/settings/incoming-mail', [], critical()))->toBeApiError(422, 'CFG-BR-01')
        ->and($this->postJson('/api/v1/settings/incoming-mail/sync', [], critical()))->toBeApiError(422, 'INB-IMAP-04')
        ->and(withinTenant(tenantA(), fn () => DB::table('collab_channel_accounts')->where('channel', 'email')->exists()))->toBeTrue()
        ->and(app(AgencyInbox::class))->toBeInstanceOf(AgencyInbox::class);
});
