<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Support\GoogleSignupFlow;
use App\Domain\Landing\Support\SignupQuote;
use App\Domain\Platform\Actions\UpdateGoogleSignup;
use App\Domain\Platform\Support\GoogleSignupSettings;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class GoogleSignupController
{
    public function available(GoogleSignupFlow $flow): JsonResponse
    {
        return response()->json(['data' => ['available' => $flow->available()]]);
    }

    public function start(Request $request, GoogleSignupFlow $flow): JsonResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'string', 'max:20', 'regex:/^[a-z0-9_-]+$/'],
            'cycle' => ['required', Rule::in(array_keys(SignupQuote::CYCLES))],
        ], ['plan.*' => 'Elige un plan.', 'cycle.*' => 'Elige mensual, anual o la prueba.']);

        return response()->json(['data' => $flow->start((string) $data['plan'], (string) $data['cycle'])]);
    }

    public function callback(Request $request, GoogleSignupFlow $flow): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:2000'],
            'state' => ['required', 'string', 'size:40'],
        ], ['*' => 'El ingreso con Google venció. Vuelve a intentarlo.']);

        return response()->json(['data' => $flow->callback((string) $data['code'], (string) $data['state'])]);
    }

    public function ticket(string $ticket, GoogleSignupFlow $flow): JsonResponse
    {
        return response()->json(['data' => $flow->profile($ticket)]);
    }

    public function settings(GoogleSignupSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->summary()]);
    }

    public function update(Request $request, UpdateGoogleSignup $update): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'client_id' => ['nullable', 'string', 'max:120', 'regex:'.GoogleSignupSettings::CLIENT_ID_PATTERN],
            'client_secret' => ['nullable', 'string', 'min:10', 'max:120'],
        ], [
            'enabled.*' => 'Indica si el alta con Google queda encendida.',
            'client_id.*' => 'Pega el ID de cliente completo; termina en .apps.googleusercontent.com.',
            'client_secret.*' => 'Pega el secreto del cliente tal como lo muestra Google Cloud.',
        ]);

        return response()->json(['data' => $update->update((bool) $data['enabled'], (string) ($data['client_id'] ?? ''), isset($data['client_secret']) ? (string) $data['client_secret'] : null, PlatformShowcaseController::user($request))]);
    }
}
