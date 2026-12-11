<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\PaymentRequest;

interface WalletPayments
{
    public function walletMethods(string $currency): array;

    public function payWallet(string $method, PaymentRequest $request, string $phone, string $code): AdapterResult;
}
