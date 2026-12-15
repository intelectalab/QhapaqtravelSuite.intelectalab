<?php

declare(strict_types=1);

namespace App\Domain\Operations\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class CashAdvanceExpensePolicy extends PermissionPolicy
{
    protected const VIEW = ['operations.view', 'finance.treasury'];

    protected const MANAGE = ['operations.assign', 'finance.treasury'];
}
