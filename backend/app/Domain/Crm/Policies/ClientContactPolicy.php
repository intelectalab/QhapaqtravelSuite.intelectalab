<?php

declare(strict_types=1);

namespace App\Domain\Crm\Policies;

use App\Domain\Crm\Models\ClientContact;
use App\Domain\Crm\Support\PortfolioGuard;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Policies\PermissionPolicy;
use Illuminate\Database\Eloquent\Model;

final class ClientContactPolicy extends PermissionPolicy
{
    protected const VIEW = ['crm.clients.manage', 'finance.receivables'];

    protected const MANAGE = ['crm.clients.manage'];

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
        assert($record instanceof ClientContact);

        return PortfolioGuard::client($user, $record->getAttribute('client_id'), 'Este contacto');
    }
}
