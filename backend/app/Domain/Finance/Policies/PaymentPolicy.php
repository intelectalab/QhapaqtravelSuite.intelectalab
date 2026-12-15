<?php

declare(strict_types=1);

namespace App\Domain\Finance\Policies;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Policies\PermissionPolicy;
use Illuminate\Database\Eloquent\Model;

final class PaymentPolicy extends PermissionPolicy
{
    protected const VIEW = ['finance.receivables', 'finance.payments.register', 'finance.payments.revert'];

    protected const MANAGE = ['finance.payments.register'];

    public function revert(User $user, Model $record): bool
    {
        return $this->any($user, ['finance.payments.revert']);
    }
}
