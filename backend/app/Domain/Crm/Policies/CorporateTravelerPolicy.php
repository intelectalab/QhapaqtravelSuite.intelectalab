<?php

declare(strict_types=1);

namespace App\Domain\Crm\Policies;

use App\Domain\Crm\Models\CorporateTraveler;
use App\Domain\Crm\Support\PortfolioGuard;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Policies\PermissionPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class CorporateTravelerPolicy extends PermissionPolicy
{
    protected const VIEW = ['crm.corporate.manage'];

    protected const MANAGE = ['crm.corporate.manage'];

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
        assert($record instanceof CorporateTraveler);

        return PortfolioGuard::client($user, DB::table('crm_corporate_accounts')->where('id', $record->getAttribute('account_id'))->value('client_id'), 'Este viajero');
    }
}
