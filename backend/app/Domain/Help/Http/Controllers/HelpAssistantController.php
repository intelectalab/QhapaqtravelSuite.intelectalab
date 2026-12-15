<?php

declare(strict_types=1);

namespace App\Domain\Help\Http\Controllers;

use App\Domain\Help\Support\HelpAssistantDesk;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HelpAssistantController
{
    public function __construct(private readonly HelpAssistantDesk $desk) {}

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:500'],
            'path' => ['nullable', 'string', 'max:300'],
        ], [
            'question.*' => 'Escribe tu pregunta (de 3 a 500 caracteres).',
            'path.*' => 'La pantalla no es válida.',
        ]);
        $user = $request->user();
        assert($user instanceof User);

        return response()->json(['data' => $this->desk->ask($user, (string) $data['question'], $data['path'] ?? null)]);
    }
}
