<?php

declare(strict_types=1);

namespace App\Domain\Growth\Ota\Supplier;

use RuntimeException;

final class OtaRefusal extends RuntimeException
{
    public const CODES = [
        'AUTHORIZATION_FAILURE',
        'INVALID_PRODUCT',
        'VALIDATION_FAILURE',
        'NO_AVAILABILITY',
        'INVALID_RESERVATION',
        'INVALID_BOOKING',
        'BOOKING_ALREADY_CANCELED',
        'BOOKING_IN_PAST',
        'INTERNAL_SYSTEM_FAILURE',
    ];

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function of(string $reason, string $message): self
    {
        return new self($reason, $message);
    }
}
