<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Concurrency\HasLockVersion;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

final class Lead extends Model
{
    use BelongsToTenant;
    use HasLockVersion;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'crm_leads';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'travel_date' => 'immutable_date',
            'pax' => 'integer',
            'score' => 'integer',
            'validated_at' => 'immutable_datetime',
            'assigned_at' => 'immutable_datetime',
            'first_contact_at' => 'immutable_datetime',
            'discarded_at' => 'immutable_datetime',
            'discarded_at_step' => 'integer',
            'converted_at' => 'immutable_datetime',
            'lock_version' => 'integer',
            'web_request' => 'array',
            'sla_due_at' => 'immutable_datetime',
            'consent' => 'array',
            'attribution' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    protected function lockVersionLabel(): string
    {
        return 'La consulta';
    }
}
