<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\UpdateOpenAi;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OpenAiSettingsController
{
    public function __construct(private readonly UpdateOpenAi $openai) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->openai->overview()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'min:20', 'max:300', 'regex:/^sk-[A-Za-z0-9_-]+$/'],
            'text_model' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9._:-]*$/'],
            'image_model' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9._:-]*$/'],
            'price_in' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'price_out' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ], [
            'api_key.*' => 'Pega la clave tal como la muestra OpenAI: empieza con «sk-» y no lleva espacios.',
            'text_model.*' => 'Escribe el nombre del modelo tal como lo publica OpenAI, por ejemplo gpt-5-mini.',
            'image_model.*' => 'Escribe el nombre del modelo de imágenes tal como lo publica OpenAI, por ejemplo gpt-image-1.',
            'price_in.*' => 'El precio de entrada va de 0 a 1000 USD por millón de tokens.',
            'price_out.*' => 'El precio de salida va de 0 a 1000 USD por millón de tokens.',
        ]);

        return response()->json(['data' => $this->openai->update($data, $this->actor($request))]);
    }

    public function test(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->openai->test($this->actor($request))]);
    }

    private function actor(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
