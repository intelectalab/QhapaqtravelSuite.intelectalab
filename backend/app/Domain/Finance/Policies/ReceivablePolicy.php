<?php

declare(strict_types=1);

namespace App\Domain\Finance\Policies;

use App\Domain\Crm\Support\PortfolioGuard;
use App\Domain\Finance\Models\Receivable;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Policies\PermissionPolicy;
use Illuminate\Database\Eloquent\Model;

final class ReceivablePolicy extends PermissionPolicy
{
    protected const VIEW = ['finance.receivables'];

    protected const MANAGE = ['finance.receivables'];

    public function view(User $user, Model $record): bool
    {
        return parent::view($user, $record) && $this->inPortfolio($user, $record);
    }

    public function update(User $user, Model $record): bool
    {
        return parent::update($user, $record) && $this->inPortfolio($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record) && $this->inPortfolio($user, $record);
    }

    private function inPortfolio(User $user, Model $record): bool
    {
        assert($record instanceof Receivable);

        return PortfolioGuard::client($user, $record->getAttribute('client_id'), 'Esta cuenta por cobrar');
    }
}
