<?php

declare(strict_types=1);

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Money\MoneyCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CashAdvance extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;

    protected $table = 'ops_cash_advances';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'service_date' => 'immutable_date',
            'amount' => MoneyCast::class.':currency',
            'expected_amount' => MoneyCast::class.':currency',
            'spent_amount' => MoneyCast::class.':currency',
            'returned_amount' => MoneyCast::class.':currency',
            'reimbursed_amount' => MoneyCast::class.':currency',
            'warnings_ack' => 'array',
            'settled_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'lock_version' => 'integer',
        ];
    }

    public function guide(): BelongsTo
    {
        return $this->belongsTo(Guide::class, 'guide_id');
    }

    protected function lockVersionLabel(): string
    {
        return 'El viático';
    }
}
