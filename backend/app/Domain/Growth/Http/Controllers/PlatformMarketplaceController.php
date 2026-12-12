<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Marketplace\MarketplacePolicy;
use App\Domain\Growth\Marketplace\MarketplaceSettlements;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PlatformMarketplaceController
{
    public const ENTITY = 'Marketplace';

    private const LABELS = ['fee_pct' => 'tarifa de plataforma', 'period' => 'periodo de liquidación', 'min_fee' => 'mínimo para facturar', 'fee_invoice' => 'comprobante de la tarifa'];

    public function settlements(MarketplaceSettlements $settlements): JsonResponse
    {
        return response()->json(['data' => $settlements->forConsole()]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => MarketplacePolicy::summary()]);
    }

    public function update(Request $request, PlatformSession $session): JsonResponse
    {
        $data = $request->validate([
            'fee_pct' => ['required', 'numeric', 'between:0,'.MarketplacePolicy::MAX_FEE_PCT, 'decimal:0,2'],
            'period' => ['required', Rule::in(array_keys(MarketplacePolicy::PERIODS))],
            'min_fee' => ['required', 'numeric', 'min:0', 'max:99999', 'decimal:0,2'],
            'fee_invoice' => ['required', Rule::in(array_keys(MarketplacePolicy::FEE_INVOICES))],
        ], [
            'fee_pct.*' => 'La tarifa de plataforma va de 0 % a '.MarketplacePolicy::MAX_FEE_PCT.' %, con hasta dos decimales.',
            'period.*' => 'Elige el periodo de liquidación.',
            'min_fee.*' => 'El mínimo para facturar es un monto en soles desde 0, con hasta dos decimales.',
            'fee_invoice.*' => 'Elige quién emite el comprobante de la tarifa.',
        ]);
        $actor = PlatformShowcaseController::user($request);
        $before = MarketplacePolicy::values();
        $after = [
            'fee_pct' => (string) Decimal::money((string) $data['fee_pct']),
            'period' => (string) $data['period'],
            'min_fee' => (string) Decimal::money((string) $data['min_fee']),
            'fee_invoice' => (string) $data['fee_invoice'],
        ];
        $changed = array_keys(array_filter($after, fn (string $value, string $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($after, $before, $changed, $actor, $session): void {
            PlatformSettings::write(MarketplacePolicy::KEY, $after, (string) $actor->getKey());

            foreach ($changed as $key) {
                $session->log(self::ENTITY, self::LABELS[$key], 'actualizar', $this->text($key, $before[$key]), $this->text($key, $after[$key]), $actor);
            }
        });

        return response()->json(['data' => MarketplacePolicy::summary()]);
    }

    private function text(string $key, string $value): string
    {
        return match ($key) {
            'fee_pct' => "{$value} %",
            'period' => MarketplacePolicy::PERIODS[$value] ?? $value,
            'min_fee' => Decimal::display($value, MarketplacePolicy::FEE_CURRENCY),
            default => ProductName::text(MarketplacePolicy::FEE_INVOICES[$value] ?? $value),
        };
    }
}
