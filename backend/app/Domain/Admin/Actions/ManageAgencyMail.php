<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Domain\Integrations\Mail\AgencyMailer;
use App\Domain\Integrations\Mail\SmtpConnector;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

final class ManageAgencyMail
{
    public function __construct(
        private readonly AgencyMailbox $mailbox,
        private readonly SmtpConnector $smtp,
        private readonly AgencyMailer $mailer,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function connect(array $input, User $actor): array
    {
        $data = Validator::make($input, [
            'provider' => ['required', Rule::in(array_keys(AgencyMailbox::PROVIDERS))],
            'address' => ['required', 'email:rfc', 'max:150'],
            'password' => ['nullable', 'string', 'max:200'],
            'from_name' => ['nullable', 'string', 'max:120'],
            'host' => ['exclude_unless:provider,otro', 'required', 'string', 'max:150', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['exclude_unless:provider,otro', 'required', 'integer', Rule::in(AgencyMailbox::ports())],
            'encryption' => ['exclude_unless:provider,otro', 'required', Rule::in(['ssl', 'tls', 'none'])],
            'test_to' => ['nullable', 'email:rfc', 'max:150'],
        ], [
            'provider.*' => 'Elige dónde está tu correo.',
            'address.*' => 'Escribe el correo desde el que vas a enviar.',
            'password.*' => 'La clave de aplicación admite hasta 200 caracteres.',
            'from_name.*' => 'El nombre del remitente admite hasta 120 caracteres.',
            'host.*' => 'Escribe el servidor SMTP de tu correo.',
            'port.*' => AgencyMailbox::localRelay() ? 'Elige el puerto: 465, 587, 25, 2525 o 1025 (Mailpit en local).' : 'Elige el puerto: 465, 587, 25 o 2525.',
            'encryption.*' => 'Elige el cifrado de la conexión.',
            'test_to.*' => 'Escribe un correo válido para recibir la prueba.',
        ])->validate();

        $before = $this->mailbox->raw();
        $password = trim((string) ($data['password'] ?? ''));
        $samePassword = $password === '' && mb_strtolower((string) ($before['address'] ?? '')) === mb_strtolower((string) $data['address']);
        $password = $samePassword ? $this->mailbox->password($before) : $password;

        if ($password === '' && ! AgencyMailbox::localRelay()) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Escribe la clave de aplicación de tu correo.', ['field' => 'password']);
        }

        $connection = $this->mailbox->connectionFrom($data, $password) ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'Completa los datos del servidor de correo.', ['field' => 'host']);
        $problem = $this->smtp->problem($connection);

        if ($problem === null) {
            try {
                $agency = (string) $this->context->tenant()->commercial_name;
                $testTo = mb_strtolower(trim((string) ($data['test_to'] ?? '')));
                $this->mailer->deliver($connection, $testTo === '' ? $connection['from_address'] : $testTo, $connection['from_name'] ?: $agency, ProductName::text('Tu correo quedó conectado a {producto}'), ProductName::text("Hola:\n\nEste es un correo de prueba enviado desde {$connection['from_address']}. Desde ahora, las cotizaciones, vouchers y avisos que {$agency} envía a sus clientes salen desde esta cuenta.\n\n{producto}"), followRedirect: false);
            } catch (Throwable $exception) {
                report($exception);
                $problem = $this->smtp->explain($exception, $connection);
            }
        }

        if ($problem !== null) {
            $this->audit->log('Integración', 'correo-de-salida', 'probar_conexion', null, 'error · '.$problem);

            throw ApiException::unprocessable('MAIL-TEST-FAILED', $problem, ['field' => 'password']);
        }

        $this->mailbox->store($data, $password, $actor);
        $this->audit->log('Integración', 'correo-de-salida', 'conectar', ($before['address'] ?? null) ? (string) $before['address'] : null, AgencyMailbox::PROVIDERS[$data['provider']]['label'].' · '.mb_strtolower((string) $data['address']));

        return $this->mailbox->summary();
    }

    public function choose(array $input, User $actor): array
    {
        $use = (string) Validator::make($input, ['use' => ['required', Rule::in(AgencyMailbox::USES)]], ['use.*' => 'Elige desde qué correo salen tus envíos.'])->validate()['use'];
        $before = $this->mailbox->use();

        if ($use === $before) {
            return $this->mailbox->summary();
        }

        if ($use === 'propio' && ! $this->mailbox->active()) {
            throw ApiException::unprocessable('MAIL-OWN-MISSING', 'Primero conecta tu propio correo.', ['field' => 'use']);
        }

        $this->mailbox->choose($use, $actor);
        $this->audit->log('Integración', 'correo-de-salida', 'elegir_correo', $this->label($before), $this->label($use));

        return $this->mailbox->summary();
    }

    private function label(string $use): string
    {
        return $use === 'propio' ? 'Correo propio · '.mb_strtolower((string) ($this->mailbox->raw()['address'] ?? '')) : ProductName::text('Correo de {producto}');
    }

    public function disconnect(User $actor): array
    {
        $before = $this->mailbox->raw();

        if (($before['address'] ?? '') === '') {
            throw ApiException::unprocessable('CFG-BR-01', 'La agencia todavía no tiene un correo conectado.');
        }

        $this->mailbox->forget($actor);
        $this->audit->log('Integración', 'correo-de-salida', 'desconectar', (string) $before['address'], null);

        return $this->mailbox->summary();
    }
}
