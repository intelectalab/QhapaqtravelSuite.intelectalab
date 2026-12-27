<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Growth\Marketplace\MarketplaceSettlements as Settlements;
use App\Domain\Shared\Money\Decimal;

final class MarketplaceSettlements extends PlatformJob
{
    public const QUEUE = 'critical';

    protected function run(): string
    {
        $count = app(Settlements::class)->run($this->today());
        $skipped = $count['no_subscription'] + $count['no_fx'];

        $text = self::summary([
            $count['settlements'] ? self::plural($count['settlements'], 'liquidación cerrada', 'liquidaciones cerradas').' con '.self::plural($count['orders'], 'venta', 'ventas') : null,
            $count['invoiced'] ? self::plural($count['invoiced'], 'agencia facturada', 'agencias facturadas').' por '.Decimal::display($count['invoiced_total'], 'PEN') : null,
            $count['below_minimum'] ? self::plural($count['below_minimum'], 'agencia acumula su tarifa hasta llegar al mínimo', 'agencias acumulan su tarifa hasta llegar al mínimo') : null,
            $count['no_subscription'] ? self::plural($count['no_subscription'], 'agencia sin suscripción con tarifa por facturar', 'agencias sin suscripción con tarifa por facturar') : null,
            $count['no_fx'] ? self::plural($count['no_fx'], 'agencia sin tipo de cambio para facturar su tarifa en soles', 'agencias sin tipo de cambio para facturar su tarifa en soles') : null,
        ], 'Sin ventas del mercado entre agencias por liquidar');

        return $skipped > 0 ? $this->warn($text) : $text;
    }
}
