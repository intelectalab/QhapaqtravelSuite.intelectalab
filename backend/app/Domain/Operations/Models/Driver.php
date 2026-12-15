<?php

declare(strict_types=1);

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Driver extends Model
{
    use BelongsToTenant;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'ops_drivers';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'license_expires_on' => 'immutable_date',
            'rating' => 'decimal:1',
        ];
    }
}
