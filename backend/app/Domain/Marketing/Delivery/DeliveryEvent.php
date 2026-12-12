<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Delivery;

use Carbon\CarbonInterface;

final readonly class DeliveryEvent
{
    public const TYPES = ['delivery', 'bounce', 'complaint', 'open', 'click', 'reject'];

    public function __construct(
        public string $type,
        public string $messageId,
        public CarbonInterface $occurredAt,
        public array $addresses = [],
        public bool $permanent = false,
        public ?string $detail = null,
        public ?string $link = null,
        public ?string $userAgent = null,
    ) {}
}
