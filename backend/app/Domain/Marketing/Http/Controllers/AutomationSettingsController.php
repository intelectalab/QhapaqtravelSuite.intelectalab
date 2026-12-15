<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Marketing\Support\AutomationSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AutomationSettingsController
{
    public function show(Request $request, AutomationSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->overview($this->user($request))]);
    }

    public function update(Request $request, AutomationSettings $settings): JsonResponse
    {
        $time = ['sometimes', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'quiet_hours' => ['sometimes', 'boolean'],
            'send_from' => $time,
            'send_until' => $time,
            'lock_version' => ['nullable', 'integer'],
        ], [
            'quiet_hours.*' => 'Indica si los mensajes respetan la ventana horaria.',
            'send_from.*' => 'Elige la hora desde la que salen los mensajes.',
            'send_until.*' => 'Elige la hora hasta la que salen los mensajes.',
        ]);
        $lock = $data['lock_version'] ?? null;
        unset($data['lock_version']);

        if (array_key_exists('quiet_hours', $data)) {
            $data['quiet_hours'] = $request->boolean('quiet_hours');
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
