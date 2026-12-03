<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\AdapterResult;

interface SavesCards
{
    public function saveCard(string $token, string $email, array $holder): AdapterResult;

    public function chargeSaved(string $reference, string $amount, string $currency, string $email, string $orderId, string $description): AdapterResult;
}
