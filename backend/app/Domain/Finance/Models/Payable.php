<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Domain\Catalog\Models\Provider;
use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Money\MoneyCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Payable extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'fin_payables';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class.':currency',
            'fx_rate' => 'decimal:6',
            'due_date' => 'immutable_date',
            'paid_amount' => MoneyCast::class.':currency',
            'approved_at' => 'immutable_datetime',
            'scheduled_date' => 'immutable_date',
            'lock_version' => 'integer',
            'approval_round' => 'integer',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    protected function lockVersionLabel(): string
    {
        return 'La cuenta por pagar';
    }
}
