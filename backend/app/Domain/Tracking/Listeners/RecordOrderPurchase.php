<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Listeners;

use App\Domain\Finance\Events\PaymentApplied;
use App\Domain\Tracking\Support\SiteConversions;

final class RecordOrderPurchase
{
    public function __construct(private readonly SiteConversions $conversions) {}

    public function handle(PaymentApplied $event): void
    {
        $this->conversions->payment($event->paymentId);
    }
}
