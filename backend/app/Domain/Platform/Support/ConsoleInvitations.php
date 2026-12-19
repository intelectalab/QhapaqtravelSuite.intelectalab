<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConsoleInvitations
{
    public const HOURS = 72;

    public const PATH = '/invitacion/consola/';

    public function create(PlatformUser $user, PlatformUser $actor): string
    {
        $token = Str::random(48);
        $db = DB::connection('pgsql_platform');
        $db->table('platform_user_invitations')->where('user_id', $user->getKey())->whereNull('accepted_at')->update(['expires_at' => DB::raw('created_at')]);
        $db->table('platform_user_invitations')->insert([
            'id' => (string) Str::uuid7(),
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::HOURS),
            'created_by' => $actor->getKey(),
            'created_at' => now(),
        ]);

        return $token;
    }

    public function send(PlatformUser $user, string $token): void
    {
        $body = ProductName::text("Hola {$user->name}:\n\nTe dieron acceso a la consola de {producto} con el rol «{$user->roleLabel()}».\n\nCrea tu contraseña aquí (el enlace vence en ").self::HOURS." horas):\n{$this->link($token)}\n\n".($user->asksForCode() ? 'Al entrar por primera vez configurarás la verificación en dos pasos con Google Authenticator o Microsoft Authenticator.' : 'Para entrar solo necesitarás tu correo y la contraseña que crees.').' Nunca te enviaremos tu contraseña por correo.';

        app(QueuedMail::class)->send((string) $user->email, (string) $user->name, ProductName::text('Tu acceso a la consola de {producto}'), $body);
    }

    public function pending(PlatformUser $user): ?object
    {
        return DB::connection('pgsql_platform')->table('platform_user_invitations')->where('user_id', $user->getKey())->whereNull('accepted_at')->where('expires_at', '>', now())->latest('created_at')->first(['expires_at', 'created_at']);
    }

    public function link(string $token): string
    {
        return rtrim((string) config('app.frontend_url'), '/').self::PATH.$token;
    }
}
