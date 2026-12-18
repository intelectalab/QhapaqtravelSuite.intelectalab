<?php

declare(strict_types=1);

namespace App\Domain\Iam\Http\Controllers;

use App\Domain\Iam\Actions\ResetPassword;
use App\Domain\Iam\Support\PasswordRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PasswordController
{
    public function forgot(Request $request, ResetPassword $reset): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']], ['email.*' => 'Escribe un correo válido.']);
        $reset->forgot($data['email']);

        return response()->json(['data' => ['message' => 'Si el correo pertenece a una cuenta activa, te enviamos un enlace para restablecer la contraseña. Vence en '.ResetPassword::MINUTES.' minutos.']]);
    }

    public function reset(Request $request, ResetPassword $reset): JsonResponse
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

        return response()->json(['data' => ['email' => $reset->reset($data['email'], $data['token'], $data['password']), 'message' => 'Listo: ya puedes iniciar sesión con tu nueva contraseña.']]);
    }
}
