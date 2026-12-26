<?php

declare(strict_types=1);

namespace App\Domain\Crm\Policies;

use App\Domain\Crm\Models\Lead;
use App\Domain\Crm\Support\PortfolioGuard;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Policies\PermissionPolicy;
use Illuminate\Database\Eloquent\Model;

final class LeadPolicy extends PermissionPolicy
{
    protected const VIEW = ['crm.leads.view', 'crm.leads.manage'];

    protected const MANAGE = ['crm.leads.manage'];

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
        assert($record instanceof Lead);

        return PortfolioGuard::owner($user, $record->getAttribute('owner_id'), 'Esta consulta');
    }
}
