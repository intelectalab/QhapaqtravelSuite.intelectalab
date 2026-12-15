<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Client extends Model
{
    use BelongsToTenant;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'crm_clients';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'nps_last' => 'integer',
            'consents' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
