<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\ConsoleUsers;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ConsoleUserController
{
    public function __construct(private readonly ConsoleUsers $users) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->users->overview($this->actor($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::in(array_keys((array) config('access.platform_roles')))],
        ], $this->messages());

        return response()->json(['data' => $this->users->invite($data, $this->actor($request))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:150'],
            'role' => ['sometimes', Rule::in(array_keys((array) config('access.platform_roles')))],
        ], $this->messages());

        return response()->json(['data' => $this->users->update($id, $data, $this->actor($request))]);
    }

    public function deactivate(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->users->changeStatus($id, false, $this->actor($request))]);
    }

    public function reactivate(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->users->changeStatus($id, true, $this->actor($request))]);
    }

    public function resend(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->users->resendInvitation($id, $this->actor($request))]);
    }

    public function resetMfa(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->users->resetMfa($id, $this->actor($request))]);
    }

    public function invitation(string $token): JsonResponse
    {
        return response()->json(['data' => $this->users->showInvitation($token)]);
    }

    public function acceptInvitation(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:10', 'max:72', 'regex:/[A-Za-z]/', 'regex:/\d/', 'confirmed'],
        ], [
            'password.required' => 'Escribe una contraseña.',
            'password.min' => 'La contraseña necesita al menos 10 caracteres.',
            'password.regex' => 'Usa letras y números en la contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        return response()->json(['data' => $this->users->acceptInvitation($token, $data['password'])]);
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Escribe el nombre.',
            'name.min' => 'El nombre necesita al menos 3 letras.',
            'email.required' => 'Escribe el correo.',
            'email.email' => 'El correo no es válido.',
            'role.required' => 'Elige un rol.',
            'role.in' => 'Ese rol no existe en la consola.',
        ];
    }

    private function actor(Request $request): PlatformUser
    {
        $user = call_user_func($request->getUserResolver());

        if (! $user instanceof PlatformUser) {
            throw ApiException::forbidden('PLATFORM_ONLY', 'Esta sección es solo para la administración de la plataforma.');
        }

        return $user;
    }
}
