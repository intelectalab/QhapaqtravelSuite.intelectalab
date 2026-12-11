<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Inbox\Support\AgencyInbox;
use App\Domain\Integrations\Contracts\MailboxReader;
use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ManageAgencyInbox
{
    private const ENTITY = 'Integración';

    private const ID = 'correo-entrante';

    public function __construct(
        private readonly AgencyInbox $inbox,
        private readonly AgencyMailbox $mailbox,
        private readonly MailboxReader $reader,
        private readonly MailboxPolling $polling,
        private readonly AuditLogger $audit,
    ) {}

    public function connect(array $input, User $actor): array
    {
        $raw = $this->mailbox->raw();
        $address = mb_strtolower(trim((string) ($raw['address'] ?? '')));

        if ($address === '' || ! $this->mailbox->active($raw)) {
            throw ApiException::unprocessable('INB-IMAP-01', 'Primero conecta el correo de tu agencia: la bandeja usa la misma cuenta y la misma clave de aplicación.');
        }

        $preset = isset(AgencyInbox::SERVERS[(string) ($raw['provider'] ?? '')]);
        $data = Validator::make($input, [
            'host' => [$preset ? 'exclude' : 'required', 'string', 'max:150', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => [$preset ? 'exclude' : 'required', 'integer', Rule::in([143, 993])],
            'encryption' => [$preset ? 'exclude' : 'required', Rule::in(['ssl', 'tls', 'none'])],
            'folder' => ['nullable', 'string', 'max:80', 'regex:/^[\pL\pN ._\/-]+$/u'],
            'first_days' => ['nullable', 'integer', Rule::in(AgencyInbox::FIRST_DAYS_OPTIONS)],
        ], [
            'first_days.*' => 'Elige cuántos días atrás leer la primera vez: 1, 2, 3, 7, 14 o 30.',
            'host.*' => 'Escribe el servidor IMAP de tu correo.',
            'port.*' => 'Elige el puerto IMAP: 993 (cifrado) o 143.',
            'encryption.*' => 'Elige el cifrado de la conexión.',
            'folder.*' => 'Escribe el nombre de la carpeta tal como aparece en tu correo.',
        ])->validate();

        $config = ['enabled' => true, 'folder' => trim((string) ($data['folder'] ?? '')) ?: 'INBOX', 'first_days' => (int) ($data['first_days'] ?? $this->inbox->firstDays()), ...($preset ? [] : ['host' => $data['host'], 'port' => (int) $data['port'], 'encryption' => $data['encryption']])];
        $connection = $this->inbox->connection($config) ?? throw ApiException::unprocessable('INB-IMAP-01', 'Completa los datos del servidor IMAP.');
        $problem = $this->reader->problem($connection);

        if ($problem !== null) {
            $this->audit->log(self::ENTITY, self::ID, 'probar_conexion', null, 'error · '.$problem);

            throw ApiException::unprocessable('INB-IMAP-03', $problem, ['field' => 'host']);
        }

        $this->ensureChannel($address, $actor);
        $before = $this->inbox->config();
        $this->inbox->store($config, $actor);
        $this->audit->log(self::ENTITY, self::ID, ($before['enabled'] ?? false) ? 'actualizar' : 'conectar', ($before['enabled'] ?? false) ? $this->label($before, $address) : null, $this->label($config, $address));

        return $this->inbox->summary();
    }

    public function disconnect(User $actor): array
    {
        $before = $this->inbox->config();

        if (($before['enabled'] ?? false) !== true) {
            throw ApiException::unprocessable('CFG-BR-01', 'La bandeja todavía no lee el buzón de tu correo.');
        }

        $this->inbox->forget($actor);
        $this->audit->log(self::ENTITY, self::ID, 'desconectar', $this->label($before, (string) ($this->mailbox->raw()['address'] ?? '')), null);

        return $this->inbox->summary();
    }

    public function sync(User $actor): array
    {
        if (! $this->inbox->enabled()) {
            throw ApiException::unprocessable('INB-IMAP-04', 'Activa la lectura del buzón antes de revisarlo.');
        }

        $result = $this->polling->poll();
        $this->audit->log(self::ENTITY, self::ID, 'revisar_buzon', null, isset($result['error']) ? 'error · '.$result['error'] : "{$result['received']} correos nuevos · {$result['duplicates']} ya estaban");

        return [...$this->inbox->summary(), 'result' => $result];
    }

    private function ensureChannel(string $address, User $actor): void
    {
        $row = DB::table('collab_channel_accounts')->where('channel', 'email')->first(['id', 'mailbox', 'status']);

        if ($row === null) {
            DB::table('collab_channel_accounts')->insert(['id' => (string) Str::uuid7(), 'channel' => 'email', 'name' => 'Correo de atención', 'mailbox' => $address, 'first_response_sla_minutes' => 240, 'status' => 'activo', 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey()]);
            $this->audit->log('Cuenta de canal', 'Correo de atención · Buzón', 'crear', null, $address);

            return;
        }

        if (mb_strtolower((string) $row->mailbox) !== $address) {
            throw ApiException::unprocessable('INB-IMAP-02', 'La Bandeja recibe los correos de '.$row->mailbox.'. Cambia ese buzón en Bandeja › Canales por '.$address.' o conecta ese otro correo.');
        }

        if ($row->status === 'inactivo') {
            DB::table('collab_channel_accounts')->where('id', $row->id)->update(['status' => 'activo', 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Cuenta de canal', 'Correo de atención · Estado', 'actualizar', 'Desconectado', 'Conectado');
        }
    }

    private function label(array $config, string $address): string
    {
        return $address.' · '.($config['host'] ?? 'servidor del proveedor').' · carpeta '.($config['folder'] ?? 'INBOX').' · primera lectura '.$this->inbox->firstDays($config).' días';
    }
}
