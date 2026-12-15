<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Domain\Booking\Models\Reservation;
use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Money\MoneyCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Payment extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;

    protected $table = 'fin_payments';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class.':currency',
            'fx_rate' => 'decimal:6',
            'paid_on' => 'immutable_date',
            'retries' => 'integer',
            'reverted_at' => 'immutable_datetime',
            'reported_by_agency' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class, 'receivable_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservation_id');
    }

    protected function lockVersionLabel(): string
    {
        return 'El pago';
    }
}
