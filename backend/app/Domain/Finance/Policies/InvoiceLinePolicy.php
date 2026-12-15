<?php

declare(strict_types=1);

namespace App\Domain\Finance\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class InvoiceLinePolicy extends PermissionPolicy
{
    protected const VIEW = ['finance.invoicing'];

    protected const MANAGE = ['finance.invoicing'];
}
