<?php

declare(strict_types=1);

namespace App\Domain\Booking\Casts;

use App\Domain\Booking\Support\PassengerDocument;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

final class PassengerDocumentCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return PassengerDocument::open($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return PassengerDocument::seal($value);
    }
}
