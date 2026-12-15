<?php

declare(strict_types=1);

namespace App\Domain\Booking\Models;

use App\Domain\Booking\Casts\PassengerDocumentCast;
use App\Domain\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Passenger extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'booking_passengers';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'doc_number' => PassengerDocumentCast::class,
            'birth_date' => 'immutable_date',
            'is_placeholder' => 'boolean',
            'age' => 'integer',
            'is_lead' => 'boolean',
            'pending' => 'boolean',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'reservation_id');
    }
}
