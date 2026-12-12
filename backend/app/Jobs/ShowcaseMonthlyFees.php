<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Showcase\Actions\BillShowcaseFees;

final class ShowcaseMonthlyFees extends PlatformJob
{
    public const QUEUE = 'critical';

    protected function run(): string
    {
        $count = app(BillShowcaseFees::class)->run($this->today());
        $skipped = $count['no_account'] + $count['no_subscription'];

        $text = self::summary([
            $count['invoiced'] ? self::plural($count['invoiced'], 'agencia facturada', 'agencias facturadas').' por '.Decimal::display($count['total'], 'PEN') : null,
            $count['charged'] ? self::plural($count['charged'], 'factura cobrada con tarjeta', 'facturas cobradas con tarjeta') : null,
            $count['waived'] ? self::plural($count['waived'], 'agencia sin cuenta o suscripción a la que no se cobró', 'agencias sin cuenta o suscripción a las que no se cobró') : null,
            $count['no_account'] ? self::plural($count['no_account'], ProductName::text('agencia sin cuenta en {producto} con cargos por cobrar'), ProductName::text('agencias sin cuenta en {producto} con cargos por cobrar')) : null,
            $count['no_subscription'] ? self::plural($count['no_subscription'], 'agencia sin suscripción con cargos por cobrar', 'agencias sin suscripción con cargos por cobrar') : null,
        ], 'Sin cargos de la vitrina por facturar');

        return $skipped > 0 ? $this->warn($text) : $text;
    }
}
