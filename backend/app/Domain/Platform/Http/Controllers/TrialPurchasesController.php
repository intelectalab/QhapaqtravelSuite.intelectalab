<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TrialPurchasesController
{
    private const LABELS = ['cobrar' => 'se cobran al comprar', 'bloquear' => 'se habilitan al activar el plan'];

    public function __invoke(Request $request, PlatformSettings $settings, PlatformSession $session): JsonResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:'.implode(',', PlatformSettings::TRIAL_PURCHASES)]], ['mode.*' => 'Elige qué pasa con las compras de pago único durante la prueba.']);
        $user = call_user_func($request->getUserResolver());

        if (! $user instanceof PlatformUser) {
            throw ApiException::forbidden(null, 'Esta acción es exclusiva de la consola de plataforma.');
        }

        $before = $settings->trialPurchases();

        if ($before !== $data['mode']) {
            DB::connection('pgsql_platform')->transaction(function () use ($settings, $session, $data, $before, $user): void {
                $settings->put('trial_purchases', $data['mode'], (string) $user->getKey());
                $session->log('Facturación', 'compras_en_prueba', 'editar', self::LABELS[$before], self::LABELS[$data['mode']], $user);
            });
        }

        return response()->json(['data' => ['mode' => $data['mode']]]);
    }
}
