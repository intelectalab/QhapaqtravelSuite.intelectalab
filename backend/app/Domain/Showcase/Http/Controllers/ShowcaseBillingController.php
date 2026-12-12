<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Http\Controllers;

use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Showcase\Support\ShowcaseBillingPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ShowcaseBillingController
{
    public const ENTITY = 'Cobro de la vitrina';

    public function show(): JsonResponse
    {
        return response()->json(['data' => ShowcaseBillingPolicy::summary()]);
    }

    public function update(Request $request, PlatformSession $session): JsonResponse
    {
        $data = $request->validate([
            'unmarked' => ['sometimes', 'required', Rule::in(array_keys(ShowcaseBillingPolicy::UNMARKED))],
            'tax' => ['sometimes', 'required', Rule::in(array_keys(ShowcaseBillingPolicy::TAX))],
            'card' => ['sometimes', 'required', Rule::in(array_keys(ShowcaseBillingPolicy::CARD))],
            'without_account' => ['sometimes', 'required', Rule::in(array_keys(ShowcaseBillingPolicy::WITHOUT_ACCOUNT))],
        ], [
            'unmarked.*' => 'Elige qué pasa con las reservas sin marcar al cierre del mes.',
            'tax.*' => 'Elige si el IGV se suma encima de los cargos o ya está incluido.',
            'card.*' => 'Elige si la factura de la vitrina se cobra con la tarjeta al emitirla.',
            'without_account.*' => 'Elige qué pasa con los cargos de agencias sin cuenta o suscripción.',
        ]);
        $actor = PlatformShowcaseController::user($request);
        $before = ShowcaseBillingPolicy::values();
        $after = [...$before, ...$data];
        $changed = array_filter(array_keys(ShowcaseBillingPolicy::FIELDS), fn (string $field): bool => $before[$field] !== $after[$field]);

        if ($changed === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($after, $before, $changed, $actor, $session): void {
            PlatformSettings::write(ShowcaseBillingPolicy::KEY, $after, (string) $actor->getKey());

            foreach ($changed as $field) {
                [$labels, , $subject] = ShowcaseBillingPolicy::FIELDS[$field];
                $session->log(self::ENTITY, $subject, 'actualizar', $labels[$before[$field]], $labels[$after[$field]], $actor);
            }
        });

        return response()->json(['data' => ShowcaseBillingPolicy::summary()]);
    }
}
