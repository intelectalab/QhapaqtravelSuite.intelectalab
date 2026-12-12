<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Marketing\Support\EmailBlocks;
use App\Domain\Marketing\Support\MarketingMeasurement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MeasurementController
{
    public function show(Request $request, MarketingMeasurement $measurement): JsonResponse
    {
        return response()->json(['data' => $measurement->overview($this->user($request))]);
    }

    public function update(Request $request, MarketingMeasurement $measurement): JsonResponse
    {
        $data = $request->validate([
            'attribution_days' => ['sometimes', 'integer', 'between:1,90'],
            'own_tracking' => ['sometimes', 'string', 'in:'.implode(',', array_keys(MarketingMeasurement::TRACKING))],
            'automated_opens' => ['sometimes', 'string', 'in:'.implode(',', array_keys(MarketingMeasurement::AUTOMATED_OPENS))],
            'soft_bounce_limit' => ['sometimes', 'integer', 'between:1,10'],
            'cart_abandoned_minutes' => ['sometimes', 'integer', 'between:15,1440'],
            'lock_version' => ['nullable', 'integer'],
        ], [
            'attribution_days.*' => 'La ventana de atribución va de 1 a 90 días.',
            'own_tracking.*' => 'Elige cuándo medir aperturas y clics.',
            'automated_opens.*' => 'Elige qué hacer con las aperturas automáticas.',
            'soft_bounce_limit.*' => 'Los rebotes temporales antes de bloquear van de 1 a 10.',
            'cart_abandoned_minutes.*' => 'El carrito se considera abandonado entre 15 y 1440 minutos sin actividad.',
        ]);
        $lock = $data['lock_version'] ?? null;
        unset($data['lock_version']);
        $values = array_map(fn (mixed $value): mixed => is_numeric($value) ? (int) $value : $value, $data);
        $changed = $measurement->save($values, $lock === null ? null : (int) $lock, $this->user($request));

        return response()->json(['data' => [...$measurement->overview($this->user($request)), 'changed' => $changed]]);
    }

    public function unblock(string $id, EmailBlocks $blocks): Response
    {
        $blocks->unblock($id);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
