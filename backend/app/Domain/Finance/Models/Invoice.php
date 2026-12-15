<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Domain\Crm\Models\Client;
use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Money\MoneyCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Invoice extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;

    protected $table = 'fin_invoices';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'correlative' => 'integer',
            'issue_date' => 'immutable_date',
            'customer_domiciled' => 'boolean',
            'fx_rate' => 'decimal:6',
            'taxable_amount' => MoneyCast::class.':currency',
            'igv_amount' => MoneyCast::class.':currency',
            'exempt_amount' => MoneyCast::class.':currency',
            'total_amount' => MoneyCast::class.':currency',
            'ose_responded_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'lock_version' => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    protected function lockVersionLabel(): string
    {
        return 'El comprobante';
    }
}
