<?php

declare(strict_types=1);

namespace App\Domain\Iam\Http\Controllers;

use App\Domain\Iam\Actions\ResetPassword;
use App\Domain\Iam\Support\PasswordResetTokens;
use App\Domain\Iam\Support\PasswordRules;
use App\Domain\Platform\Actions\ResetConsolePassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PasswordController
{
    public function forgot(Request $request, ResetPassword $reset, ResetConsolePassword $console): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']], ['email.*' => 'Escribe un correo válido.']);
        $console->owns($data['email']) ? $console->forgot($data['email']) : $reset->forgot($data['email']);

        return response()->json(['data' => ['message' => 'Si el correo pertenece a una cuenta activa, te enviamos un enlace para restablecer la contraseña. Vence en '.PasswordResetTokens::MINUTES.' minutos.']]);
    }

    public function reset(Request $request, ResetPassword $reset, ResetConsolePassword $console): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'token' => ['required', 'string', 'max:120'],
            'password' => PasswordRules::staff(),
        ], [
            'email.*' => 'Escribe un correo válido.',
            'token.*' => 'El enlace no es válido.',
            ...PasswordRules::staffMessages(),
        ]);

        $account = $console->issued($data['email'], $data['token']) ? $console : $reset;

        return response()->json(['data' => ['email' => $account->reset($data['email'], $data['token'], $data['password']), 'message' => 'Listo: ya puedes iniciar sesión con tu nueva contraseña.']]);
    }
}
