<?php

declare(strict_types=1);

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CashAdvanceExpense extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'ops_cash_advance_expenses';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'spent_on' => 'immutable_date',
            'captured_at' => 'immutable_datetime',
            'captured_offline' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'removed_at' => 'immutable_datetime',
        ];
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(CashAdvance::class, 'advance_id');
    }
}
