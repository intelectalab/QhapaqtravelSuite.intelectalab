<?php

declare(strict_types=1);

namespace App\Domain\Operations\Models;

use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class RoomingSend extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'ops_rooming_sends';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'guests' => 'integer',
            'rooms' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
