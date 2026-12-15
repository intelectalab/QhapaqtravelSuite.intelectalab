<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Domain\Booking\Models\Reservation;
use App\Domain\Crm\Models\Client;
use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Money\MoneyCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Receivable extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'fin_receivables';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class.':currency',
            'fx_rate' => 'decimal:6',
            'paid_amount' => MoneyCast::class.':currency',
            'due_date' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'last_reminder_at' => 'immutable_datetime',
            'lock_version' => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservation_id');
    }

    protected function lockVersionLabel(): string
    {
        return 'La cuenta por cobrar';
    }
}
