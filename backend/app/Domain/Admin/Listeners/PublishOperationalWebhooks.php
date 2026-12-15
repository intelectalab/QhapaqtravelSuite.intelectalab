<?php

declare(strict_types=1);

namespace App\Domain\Admin\Listeners;

use App\Domain\Admin\Support\OperationalWebhooks;
use App\Domain\Booking\Events\ReservationCancelled;
use App\Domain\Finance\Events\PaymentApplied;

final class PublishOperationalWebhooks
{
    public const EVENTS = [ReservationCancelled::class, PaymentApplied::class];

    public function __construct(private readonly OperationalWebhooks $webhooks) {}

    public function handle(ReservationCancelled|PaymentApplied $event): void
    {
        $event instanceof ReservationCancelled ? $this->webhooks->reservationCancelled($event->reservationId) : $this->webhooks->paymentApplied($event->paymentId);
    }
}
