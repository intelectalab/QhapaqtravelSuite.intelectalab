<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Domain\Booking\Casts\PassengerDocumentCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CorporateTraveler extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'crm_corporate_travelers';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'doc_number' => PassengerDocumentCast::class,
        ];
    }
}
