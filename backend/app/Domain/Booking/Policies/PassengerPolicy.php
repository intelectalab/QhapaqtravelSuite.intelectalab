<?php

declare(strict_types=1);

namespace App\Domain\Booking\Policies;

use App\Domain\Booking\Models\Passenger;
use App\Domain\Crm\Support\PortfolioGuard;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Policies\PermissionPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class PassengerPolicy extends PermissionPolicy
{
    protected const VIEW = ['reservations.view'];

    protected const MANAGE = ['reservations.modify'];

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
        assert($record instanceof Passenger);

        return PortfolioGuard::owner($user, DB::table('booking_reservations')->where('id', $record->getAttribute('reservation_id'))->value('owner_id'), 'Este pasajero');
    }
}
