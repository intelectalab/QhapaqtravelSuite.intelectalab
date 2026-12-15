<?php

declare(strict_types=1);

namespace App\Domain\Operations\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\GuideSpecialties;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuideSpecialtyController
{
    public function __construct(private readonly GuideSpecialties $specialties) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->specialties->list()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => ['id' => $this->specialties->save(null, $this->validated($request), $this->user($request))]], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => ['id' => $this->specialties->save($id, $this->validated($request), $this->user($request))]]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->specialties->archive($id, $this->user($request));

        return response()->json(['data' => ['id' => $id]]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
        ], [
            'name.*' => 'Escribe el nombre de la especialidad (3 a 60 caracteres).',
            'description.*' => 'La descripción admite hasta 200 caracteres.',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
