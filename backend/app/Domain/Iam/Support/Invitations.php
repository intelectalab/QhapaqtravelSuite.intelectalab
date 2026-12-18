<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Crm\Support\ClientLocale;
use App\Domain\Iam\Models\User;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Invitations
{
    public const HOURS = 72;

    public function create(User $user, string $tenantId, string $invitedBy, bool $requireMfa = true): string
    {
        $token = Str::random(48);
        DB::table('iam_user_invitations')->where('user_id', $user->getKey())->whereNull('accepted_at')->update(['expires_at' => now()]);
        DB::table('iam_user_invitations')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::HOURS),
            'require_mfa' => $requireMfa,
            'invited_by' => $invitedBy,
        ]);

        return $token;
    }

    public function send(Tenant|string $tenant, string $email, string $name, string $agency, string $token, bool $isAdmin = false): void
    {
        $role = $isAdmin ? 'Se creó la cuenta de '.$agency.ProductName::text(' en {producto} y eres su administrador.') : $agency.ProductName::text(' te invitó a {producto}.');
        $body = "Hola {$name}:\n\n{$role}\n\nDefine tu contraseña aquí (el enlace vence en ".self::HOURS." horas):\n{$this->link($token)}\n\nNunca te enviaremos tu contraseña por correo.";

        app(QueuedMail::class)->sendAsAgencyOf($tenant, $email, $name, ProductName::text("Invitación a {producto} · {$agency}"), $body);
    }

    public function sendPortal(string $email, string $name, string $agency, string $token): void
    {
        $locale = app(ClientLocale::class)->forEmail($email);
        $replace = ['name' => $name, 'agency' => $agency, 'hours' => self::HOURS, 'link' => $this->link($token)];

        app(QueuedMail::class)->sendAsAgency($email, $name, __('correos.portal_cliente.asunto', $replace, $locale), __('correos.portal_cliente.texto', $replace, $locale));
    }

    private function link(string $token): string
    {
        return rtrim((string) config('app.frontend_url'), '/')."/invitacion/{$token}";
    }
}
