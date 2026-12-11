<?php

declare(strict_types=1);

namespace App\Domain\Booking\Support;

use App\Domain\Admin\Support\TenantSettings;
use Illuminate\Support\Facades\DB;

final class ConversionStatus
{
    public const CONFIRMED = 'confirmada';

    public const SUPPLIER = 'pendiente_proveedor';

    public const OPTIONS = [self::CONFIRMED, self::SUPPLIER];

    public const KEY = 'converted_status';

    public function __construct(private readonly TenantSettings $settings) {}

    public function chosen(): string
    {
        $value = $this->settings->section('policies')[self::KEY] ?? self::CONFIRMED;

        return in_array($value, self::OPTIONS, true) ? $value : self::CONFIRMED;
    }

    public function forReservation(string $reservationId): string
    {
        if ($this->chosen() !== self::SUPPLIER) {
            return self::CONFIRMED;
        }

        $waiting = DB::table('booking_reservation_services')->where('reservation_id', $reservationId)->where('is_required', true)
            ->whereNotNull('provider_id')->whereIn('status', ['pendiente', 'solicitado'])->exists();

        return $waiting ? self::SUPPLIER : self::CONFIRMED;
    }
}
