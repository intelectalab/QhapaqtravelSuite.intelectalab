<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Actions\AnswerLandingChat;
use App\Domain\Landing\Actions\UpdateLandingChat;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LandingChatController
{
    public function show(LandingChatSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->public()]);
    }

    public function reply(Request $request, AnswerLandingChat $answer): JsonResponse
    {
        return response()->json(['data' => $answer($request)]);
    }

    public function handoff(Request $request, AnswerLandingChat $answer): JsonResponse
    {
        return response()->json(['data' => $answer->handoff($request)]);
    }

    public function settings(LandingChatSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->summary()]);
    }

    public function update(Request $request, UpdateLandingChat $update): JsonResponse
    {
        [$maxFrom, $maxTo] = LandingChatSettings::LIMITS['max_messages'];
        [$ipFrom, $ipTo] = LandingChatSettings::LIMITS['per_ip_hour'];
        [$keepFrom, $keepTo] = LandingChatSettings::LIMITS['retention_days'];
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'welcome' => ['required', 'string', 'min:10', 'max:280'],
            'max_messages' => ['required', 'integer', "between:{$maxFrom},{$maxTo}"],
            'per_ip_hour' => ['required', 'integer', "between:{$ipFrom},{$ipTo}"],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?[0-9\s-]{9,20}$/'],
            'sales_email' => ['nullable', 'email:rfc', 'max:190'],
            'retention_days' => ['sometimes', 'integer', "between:{$keepFrom},{$keepTo}"],
        ], [
            'enabled.*' => ProductName::text('Indica si {asistente} queda encendido.'),
            'welcome.*' => 'El mensaje de bienvenida va de 10 a 280 caracteres.',
            'max_messages.*' => "Las preguntas por conversación van de {$maxFrom} a {$maxTo}.",
            'per_ip_hour.*' => "Las preguntas por hora van de {$ipFrom} a {$ipTo}.",
            'whatsapp.*' => 'Escribe el número con código de país, por ejemplo +51 987 654 321.',
            'sales_email.*' => 'Escribe un correo válido para el equipo comercial.',
            'retention_days.*' => "Las conversaciones se guardan de {$keepFrom} a {$keepTo} días.",
        ]);

        return response()->json(['data' => $update->update($data, PlatformShowcaseController::user($request))]);
    }
}
