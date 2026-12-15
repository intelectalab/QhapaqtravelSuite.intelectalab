<?php

declare(strict_types=1);

namespace App\Domain\Channels\Models;

use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Money\MoneyCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class EcommerceOrder extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;

    protected $table = 'channel_ecom_orders';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'ordered_at' => 'immutable_datetime',
            'service_date' => 'immutable_date',
            'pax_adults' => 'integer',
            'pax_children' => 'integer',
            'pax_total' => 'integer',
            'config_snapshot' => 'array',
            'price_snapshot' => 'array',
            'discount_amount' => MoneyCast::class.':currency',
            'total' => MoneyCast::class.':currency',
            'fx_rate' => 'decimal:6',
            'cost_total' => MoneyCast::class.':currency',
            'hold_expires_at' => 'immutable_datetime',
            'buyer_snapshot' => 'array',
            'utm' => 'array',
            'deposit_pct' => 'decimal:2',
            'amount_due_now' => MoneyCast::class.':currency',
            'balance_due_date' => 'immutable_date',
            'billing' => 'array',
            'consents' => 'array',
            'lock_version' => 'integer',
        ];
    }

    protected function lockVersionLabel(): string
    {
        return 'El pedido';
    }
}
