<?php

declare(strict_types=1);

namespace App\Domain\Finance\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class PayablePolicy extends PermissionPolicy
{
    protected const VIEW = ['finance.payables'];

    protected const MANAGE = ['finance.payables'];
}
