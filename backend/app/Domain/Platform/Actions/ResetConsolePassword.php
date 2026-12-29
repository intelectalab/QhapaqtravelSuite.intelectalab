<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Iam\Support\PasswordResetTokens;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Platform\Support\SupportSessions;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ResetConsolePassword
{
    private const CONNECTION = 'pgsql_platform';

    private const ENTITY = 'Sesión de plataforma';

    public function __construct(
        private readonly PasswordResetTokens $tokens,
        private readonly PlatformSession $session,
        private readonly QueuedMail $mail,
        private readonly SupportSessions $support,
    ) {}

    public function owns(string $email): bool
    {
        return $this->session->owns($email);
    }

    public function issued(string $email, string $token): bool
    {
        return $this->tokens->matches($this->key($email), $token);
    }

    public function forgot(string $email): void
    {
        $user = $this->user($email);

        if ($user === null) {
            return;
        }

        $token = DB::connection(self::CONNECTION)->transaction(function () use ($user): string {
            $this->session->log(self::ENTITY, (string) $user->email, 'solicitar_restablecimiento', after: 'Enlace enviado');

            return $this->tokens->issue($this->key((string) $user->email));
        });
        $this->send($user, $token);
    }

    public function reset(string $email, string $token, string $password): string
    {
        $key = $this->key($email);
        $this->tokens->ensureValid($key, $token);
        $user = $this->user($email) ?? throw PasswordResetTokens::invalid();

        DB::connection(self::CONNECTION)->transaction(function () use ($user, $key, $password): void {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete();
            $this->support->revoke((string) $user->getKey());
            $this->tokens->forget($key);
            $this->session->log(self::ENTITY, (string) $user->email, 'restablecer_contrasena', after: 'Contraseña nueva');
        });

        return (string) $user->email;
    }

    private function user(string $email): ?PlatformUser
    {
        return PlatformUser::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->where('status', 'activo')->first();
    }

    private function key(string $email): string
    {
        return PasswordResetTokens::consoleKey(Str::lower(trim($email)));
    }

    private function send(PlatformUser $user, string $token): void
    {
        $link = PasswordResetTokens::link($token, (string) $user->email);
        $body = ProductName::text("Hola {$user->name}:\n\nRecibimos un pedido para restablecer tu contraseña de la consola de {producto}.\n\nDefine una nueva aquí (el enlace vence en ").PasswordResetTokens::MINUTES." minutos y solo sirve una vez):\n{$link}\n\n".($user->asksForCode() ? "Al entrar te seguiremos pidiendo el código de tu aplicación de autenticación.\n\n" : '').'Si no lo pediste, ignora este correo: tu contraseña actual sigue vigente.';

        $this->mail->send((string) $user->email, (string) $user->name, ProductName::text('Restablece tu contraseña · Consola de {producto}'), $body);
    }
}
