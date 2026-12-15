<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Provider extends Model
{
    use BelongsToTenant;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'catalog_providers';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'stars' => 'integer',
            'contract_start' => 'immutable_date',
            'contract_end' => 'immutable_date',
            'rating' => 'decimal:1',
            'response_sla_hours' => 'integer',
        ];
    }
}
