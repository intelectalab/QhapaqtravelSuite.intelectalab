<?php

declare(strict_types=1);

namespace App\Domain\Iam\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\PasswordResetTokens;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Platform\Support\TenantResolver;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Mail\QueuedMail;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class ResetPassword
{
    private const CONNECTION = 'pgsql_platform';

    public function __construct(
        private readonly TenantResolver $tenants,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly PasswordResetTokens $tokens,
    ) {}

    public function forgot(string $email): void
    {
        $email = Str::lower(trim($email));
        $user = $this->user($email);

        if ($user === null) {
            return;
        }

        $token = $this->db()->transaction(function () use ($email, $user): string {
            $this->log($user, 'solicitar_restablecimiento', null, 'Enlace enviado');

            return $this->tokens->issue($email);
        });
        $this->send($user, $token);
    }

    public function reset(string $email, string $token, string $password): string
    {
        $email = Str::lower(trim($email));
        $this->tokens->ensureValid($email, $token);
        $user = $this->user($email) ?? throw PasswordResetTokens::invalid();

        $this->db()->transaction(function () use ($email, $password, $user): void {
            $this->db()->table('iam_users')->where('id', $user->id)->update(['password' => Hash::make($password), 'updated_at' => now()]);
            $this->db()->table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->where('tokenable_id', $user->id)->delete();
            $this->tokens->forget($email);
            $this->log($user, 'restablecer_contrasena', null, 'Contraseña nueva');
        });

        return $email;
    }

    private function user(string $email): ?object
    {
        $tenant = $this->tenants->byEmail($email);

        if ($tenant === null || $tenant->status === 'suspendido') {
            return null;
        }

        return $this->db()->table('iam_users as u')
            ->join('tenants as t', 't.id', '=', 'u.tenant_id')
            ->where('u.tenant_id', $tenant->tenant_id)
            ->whereRaw('lower(u.email) = ?', [$email])
            ->whereNull('u.deleted_at')
            ->where('u.status', 'activo')
            ->first(['u.id', 'u.tenant_id', 'u.code', 'u.name', 'u.email', 't.commercial_name as agency']);
    }

    private function send(object $user, string $token): void
    {
        $link = PasswordResetTokens::link($token, (string) $user->email);
        $body = ProductName::text("Hola {$user->name}:\n\nRecibimos un pedido para restablecer tu contraseña de {$user->agency} en {producto}.\n\nDefine una nueva aquí (el enlace vence en ").PasswordResetTokens::MINUTES." minutos y solo sirve una vez):\n{$link}\n\nSi no lo pediste, ignora este correo: tu contraseña actual sigue vigente.";

        app(QueuedMail::class)->sendAsAgencyOf((string) $user->tenant_id, (string) $user->email, (string) $user->name, "Restablece tu contraseña · {$user->agency}", $body);
    }

    private function log(object $user, string $action, ?string $before, ?string $after): void
    {
        $previous = $this->context->id();
        $this->context->set((string) $user->tenant_id);
        $this->audit->log('Sesión', (string) ($user->code ?? $user->email), $action, $before, $after, connection: self::CONNECTION);
        $previous === null ? $this->context->clear() : $this->context->set($previous);
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(self::CONNECTION);
    }
}
