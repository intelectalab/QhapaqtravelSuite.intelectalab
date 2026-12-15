<?php

declare(strict_types=1);

namespace App\Domain\Channels\Models;

use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EcommercePassenger extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'channel_ecom_passengers';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'birth_date' => 'immutable_date',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(EcommerceOrder::class, 'order_id');
    }
}
