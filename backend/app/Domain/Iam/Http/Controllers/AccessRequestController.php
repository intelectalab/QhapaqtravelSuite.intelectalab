<?php

declare(strict_types=1);

namespace App\Domain\Iam\Http\Controllers;

use App\Domain\Iam\Actions\ResolveAccessRequest;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\AccessRequestDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AccessRequestController
{
    public function __construct(private readonly AccessRequestDirectory $directory, private readonly ResolveAccessRequest $resolve) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->directory->list()]);
    }

    public function grant(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['role' => ['nullable', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:300']], ['role.*' => 'Elige un rol de la lista.', 'note.*' => 'El mensaje puede tener hasta 300 caracteres.']);
        $this->resolve->grant($id, $data['role'] ?? null, $data['note'] ?? null, $this->user($request));

        return response()->json(['data' => ['id' => $id, 'status' => 'atendida']]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.*' => 'Escribe el motivo, de 5 a 300 caracteres: la persona lo verá.']);
        $this->resolve->reject($id, $data['reason'], $this->user($request));

        return response()->json(['data' => ['id' => $id, 'status' => 'rechazada']]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
