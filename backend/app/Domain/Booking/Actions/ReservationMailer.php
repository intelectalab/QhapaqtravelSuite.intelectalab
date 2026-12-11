<?php

declare(strict_types=1);

namespace App\Domain\Booking\Actions;

use App\Domain\Crm\Support\ClientLocale;
use App\Domain\Shared\Mail\QueuedMail;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class ReservationMailer
{
    public function __construct(private readonly TenantContext $context, private readonly ClientLocale $locales) {}

    public function send(string $reservationId, string $subjectKey, array $parts): void
    {
        $row = DB::table('booking_reservations as r')->join('crm_clients as c', 'c.id', '=', 'r.client_id')->where('r.id', $reservationId)->first(['r.code', 'r.client_id', 'c.name', 'c.email']);

        if (! $row || ! $row->email) {
            return;
        }

        $locale = $this->locales->forClient((string) $row->client_id);
        $agency = $this->context->tenant()->commercial_name;
        $message = implode('', array_map(fn (array $part): string => (string) __('correos.'.$part[0], $part[1] ?? [], $locale), array_filter($parts)));
        $body = __('correos.saludo', ['name' => $row->name], $locale)."\n\n{$message}\n\n".__('correos.reserva.pie', ['code' => $row->code], $locale)."\n{$agency}";

        app(QueuedMail::class)->sendAsAgency((string) $row->email, (string) $row->name, __('correos.'.$subjectKey, [], $locale)." · {$agency}", $body);
    }
}
