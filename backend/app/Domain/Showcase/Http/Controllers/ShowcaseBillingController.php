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
        $data = $request->validate(['unmarked' => ['required', Rule::in(array_keys(ShowcaseBillingPolicy::UNMARKED))]], ['unmarked.*' => 'Elige qué pasa con las reservas sin marcar al cierre del mes.']);
        $actor = PlatformShowcaseController::user($request);
        $before = ShowcaseBillingPolicy::unmarked();

        if ($before === $data['unmarked']) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($data, $before, $actor, $session): void {
            PlatformSettings::write(ShowcaseBillingPolicy::KEY, ['unmarked' => $data['unmarked']], (string) $actor->getKey());
            $session->log(self::ENTITY, 'reservas sin marcar', 'actualizar', ShowcaseBillingPolicy::UNMARKED[$before], ShowcaseBillingPolicy::UNMARKED[$data['unmarked']], $actor);
        });

        return response()->json(['data' => ShowcaseBillingPolicy::summary()]);
    }
}
