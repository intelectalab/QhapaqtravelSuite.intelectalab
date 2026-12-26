<?php

declare(strict_types=1);

namespace App\Domain\Crm\Http\Controllers;

use App\Domain\Crm\Support\LeadIntent;
use App\Domain\Crm\Support\LeadResponseClock;
use App\Domain\Crm\Support\LeadSettings;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LeadResponseController
{
    public function times(Request $request, LeadResponseClock $clock): JsonResponse
    {
        $data = $request->validate(['days' => ['nullable', 'integer', 'in:'.implode(',', LeadResponseClock::PERIODS)]], ['days.in' => 'Elige 7, 30 o 90 días.']);

        return response()->json(['data' => $clock->medians($this->user($request), (int) ($data['days'] ?? 30))]);
    }

    public function settings(Request $request, LeadSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->overview($this->user($request))]);
    }

    public function saveSettings(Request $request, LeadSettings $settings): JsonResponse
    {
        $minutes = ['sometimes', 'integer', 'between:'.LeadSettings::MIN_MINUTES.','.LeadSettings::MAX_MINUTES];
        $data = $request->validate([
            'capture_mode' => ['sometimes', 'string', 'in:'.implode(',', array_keys(LeadSettings::CAPTURE))],
            'sla_enabled' => ['sometimes', 'boolean'],
            'dispatch_minutes' => $minutes,
            'response_minutes' => $minutes,
            'escalate' => ['sometimes', 'boolean'],
            'channel_minutes' => ['sometimes', 'array'],
            'channel_minutes.*' => ['nullable', 'integer', 'between:'.LeadSettings::MIN_MINUTES.','.LeadSettings::MAX_MINUTES],
            'intent_weights' => ['sometimes', 'array'],
            'intent_weights.*' => ['required', 'integer', 'between:0,'.LeadIntent::MAX_WEIGHT],
            'lock_version' => ['nullable', 'integer'],
        ], [
            'capture_mode.*' => 'Elige qué datos pedir al registrar una consulta.',
            'sla_enabled.*' => 'Indica si se avisa cuando una consulta pasa el plazo.',
            'dispatch_minutes.*' => 'El plazo para despachar va de '.LeadSettings::MIN_MINUTES.' a '.LeadSettings::MAX_MINUTES.' minutos.',
            'response_minutes.*' => 'El plazo para el primer contacto va de '.LeadSettings::MIN_MINUTES.' a '.LeadSettings::MAX_MINUTES.' minutos.',
            'escalate.*' => 'Indica si se avisa al jefe al doble del plazo.',
            'channel_minutes.*' => 'Cada plazo por canal va de '.LeadSettings::MIN_MINUTES.' a '.LeadSettings::MAX_MINUTES.' minutos.',
            'intent_weights.*' => 'Cada peso del puntaje de intención va de 0 a '.LeadIntent::MAX_WEIGHT.'.',
        ]);
        $lock = $data['lock_version'] ?? null;
        unset($data['lock_version']);

        foreach (['dispatch_minutes', 'response_minutes'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }

        foreach (['sla_enabled', 'escalate'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $request->boolean($key);
            }
        }

        $changed = $settings->save($data, $lock === null ? null : (int) $lock, $this->user($request));

        return response()->json(['data' => [...$settings->overview($this->user($request)), 'changed' => $changed]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
