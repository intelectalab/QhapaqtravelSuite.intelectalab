<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

final class SiteLegalTexts
{
    public const TITLES = [
        'es' => ['terminos' => 'Términos y condiciones', 'privacidad' => 'Política de privacidad', 'cookies' => 'Política de cookies', 'cancelacion' => 'Política de cancelación'],
        'en' => ['terminos' => 'Terms and conditions', 'privacidad' => 'Privacy policy', 'cookies' => 'Cookie policy', 'cancelacion' => 'Cancellation policy'],
    ];

    public static function title(string $slug, string $locale): string
    {
        return self::TITLES[self::locale($locale)][$slug];
    }

    public static function sections(string $slug, string $locale, array $agency, array $policies, int $claimsDays): array
    {
        return self::locale($locale) === 'en' ? self::english($slug, $agency, $policies, $claimsDays) : self::spanish($slug, $agency, $policies, $claimsDays);
    }

    private static function locale(string $locale): string
    {
        return $locale === 'en' ? 'en' : 'es';
    }

    private static function spanish(string $slug, array $agency, array $policies, int $claimsDays): array
    {
        $name = $agency['legal_name'] ?: $agency['name'];
        $contact = trim(implode(' · ', array_filter([$agency['email'], $agency['phone']])));
        $advance = (int) ($policies['advance_pct'] ?? 0);
        $balanceDays = (int) ($policies['balance_days_before'] ?? 0);
        $cancel = $policies['cancel_text'] ?? 'Las penalidades dependen de los días de anticipación con que se cancela.';
        $noShow = $policies['noshow_text'] ?? 'Si el pasajero no se presenta, el servicio se cobra completo.';
        $refund = $policies['refund_text'] ?? 'Los reembolsos se hacen por el mismo medio de pago.';

        return match ($slug) {
            'terminos' => [
                'Términos y condiciones' => ["Estas condiciones rigen las reservas hechas en el sitio web de {$agency['name']}, operado por {$name}, RUC {$agency['ruc']}".($agency['registry'] ? ", {$agency['registry']}" : '').'.'],
                'La reserva' => ['La reserva queda confirmada con el pago del total o del adelanto que indica cada producto y con el número de reserva que enviamos por correo. Los precios son por persona, en la moneda mostrada, e incluyen los impuestos que correspondan.'],
                'Pagos y saldo' => [$advance > 0 && $advance < 100 ? "En las reservas asistidas por un asesor se abona el {$advance} % para confirmar y el saldo vence ".($balanceDays > 0 ? "{$balanceDays} días antes de la salida." : 'el día de la salida.') : 'Las reservas se confirman con el pago total.', 'En el sitio web, cada producto indica si admite adelanto, el porcentaje y la fecha de vencimiento del saldo.'],
                'Cambios' => [$policies['modify_text'] ?? 'Los cambios están sujetos a disponibilidad y a la diferencia de tarifa.'],
                'Cancelaciones' => [$cancel, 'Cada producto puede tener su propia política, que se muestra en su ficha antes de pagar.'],
                'No presentación' => [$noShow],
                'Reembolsos' => [$refund],
                'Reclamos' => ["Contamos con Libro de Reclamaciones virtual. Respondemos en un plazo máximo de {$claimsDays} días hábiles."],
            ],
            'privacidad' => [
                'Política de privacidad' => ["{$name}, RUC {$agency['ruc']}".($agency['address'] ? ", con domicilio en {$agency['address']}" : '').', trata tus datos personales conforme a la Ley N.° 29733, Ley de Protección de Datos Personales, y su reglamento.'],
                'Qué datos usamos' => ['- Datos de contacto: nombre, correo, teléfono y país.', '- Datos de los viajeros: documento de identidad, fecha de nacimiento, nacionalidad y restricciones alimentarias o de salud que nos indiques.', '- Datos de la compra: productos, fechas, pagos y comprobantes.'],
                'Para qué los usamos' => ['- Gestionar tu reserva, emitir vouchers y comprobantes, y coordinar con los proveedores del viaje.', '- Atender consultas, reclamos y solicitudes.', '- Enviarte el boletín solo si lo aceptaste; puedes darte de baja cuando quieras.'],
                'Con quién los compartimos' => ['Solo con los proveedores que prestan los servicios de tu viaje (hoteles, transporte, entradas, guías) y con las entidades que la ley exige, como SUNAT para los comprobantes.'],
                'Tus derechos' => ['Puedes ejercer tus derechos de acceso, rectificación, cancelación y oposición escribiendo a '.($contact !== '' ? $contact : 'nuestros canales de atención').' o desde «Mi cuenta» en el portal del cliente.'],
            ],
            'cookies' => [
                'Política de cookies' => ['Este sitio usa solo cookies técnicas, necesarias para que funcione. No usamos cookies de publicidad ni de seguimiento de terceros.'],
                'Cookies que usamos' => ['- Carrito: guarda los productos que agregas mientras compras.', '- Pedido: recuerda el pedido recién pagado para mostrar su confirmación.', '- Idioma: recuerda si navegas en español o en inglés.', '- Sesión: mantiene tu sesión iniciada en el portal del cliente.'],
                'Cómo controlarlas' => ['Puedes borrarlas desde la configuración de tu navegador. Si lo haces, se vaciará el carrito y tendrás que elegir el idioma otra vez.'],
            ],
            default => [
                'Política de cancelación' => [$cancel],
                'Cambios de fecha' => [$policies['modify_text'] ?? 'Sujetos a disponibilidad y a la diferencia de tarifa.'],
                'No presentación' => [$noShow],
                'Reembolsos' => [$refund],
                'Por producto' => ['Algunos productos tienen condiciones propias (por ejemplo, trenes o entradas nominativas). Se muestran en la ficha de cada producto antes de pagar.'],
            ],
        };
    }

    private static function english(string $slug, array $agency, array $policies, int $claimsDays): array
    {
        $name = $agency['legal_name'] ?: $agency['name'];
        $contact = trim(implode(' · ', array_filter([$agency['email'], $agency['phone']])));
        $advance = (int) ($policies['advance_pct'] ?? 0);
        $balanceDays = (int) ($policies['balance_days_before'] ?? 0);
        $cancel = [$policies['cancel_text'] ?? 'Penalties depend on how many days before departure the booking is cancelled.'];
        $modify = [$policies['modify_text'] ?? 'Changes are subject to availability and to any difference in rate.'];
        $noShow = [$policies['noshow_text'] ?? 'If the traveler does not show up, the full service is charged.'];
        $refund = [$policies['refund_text'] ?? 'Refunds are made through the same payment method.'];
        $own = array_filter([$policies['cancel_text'] ?? null, $policies['modify_text'] ?? null, $policies['noshow_text'] ?? null, $policies['refund_text'] ?? null]) === [] ? [] : ['Policy wording' => ['The agency writes its own policy texts in Spanish; they are shown here as published.']];

        return match ($slug) {
            'terminos' => [
                'Terms and conditions' => ["These terms govern bookings made on the website of {$agency['name']}, operated by {$name}, RUC (Peruvian tax ID) {$agency['ruc']}".($agency['registry'] ? ", {$agency['registry']}" : '').'.'],
                'Your booking' => ['A booking is confirmed once the full amount or the deposit shown for each product is paid and we email you the booking number. Prices are per person, in the currency shown, and include any applicable taxes.'],
                'Payments and balance' => [$advance > 0 && $advance < 100 ? "For bookings handled by an advisor, a {$advance} % deposit confirms the booking and the balance is due ".($balanceDays > 0 ? "{$balanceDays} days before departure." : 'on the day of departure.') : 'Bookings are confirmed with full payment.', 'On the website, each product shows whether it accepts a deposit, the percentage and the balance due date.'],
                'Changes' => $modify,
                'Cancellations' => [...$cancel, 'Each product may have its own policy, shown on its page before you pay.'],
                'No-show' => $noShow,
                'Refunds' => $refund,
                'Complaints' => ["We keep an online Complaints Book as required by Peruvian law. We reply within {$claimsDays} business days at most."],
                ...$own,
            ],
            'privacidad' => [
                'Privacy policy' => ["{$name}, RUC (Peruvian tax ID) {$agency['ruc']}".($agency['address'] ? ", registered at {$agency['address']}" : '').', processes your personal data under Peru\'s Personal Data Protection Law 29733 and its regulations.'],
                'Data we use' => ['- Contact details: name, email, phone and country.', '- Traveler details: ID document, date of birth, nationality and any dietary or health requirements you tell us about.', '- Purchase details: products, dates, payments and receipts.'],
                'Why we use it' => ['- To manage your booking, issue vouchers and receipts, and coordinate with the suppliers of your trip.', '- To answer enquiries, complaints and requests.', '- To send you the newsletter only if you agreed to it; you can unsubscribe at any time.'],
                'Who we share it with' => ['Only with the suppliers that provide the services of your trip (hotels, transport, tickets, guides) and with the authorities required by law, such as SUNAT (Peru\'s tax agency) for receipts.'],
                'Your rights' => ['You can exercise your rights of access, rectification, cancellation and objection by writing to '.($contact !== '' ? $contact : 'our contact channels').' or from «My account» in the customer portal.'],
            ],
            'cookies' => [
                'Cookie policy' => ['This site only uses technical cookies that it needs to work. We do not use advertising or third-party tracking cookies.'],
                'Cookies we use' => ['- Cart: keeps the products you add while you shop.', '- Order: remembers the order you just paid to show its confirmation.', '- Language: remembers whether you browse in Spanish or English.', '- Session: keeps you signed in to the customer portal.'],
                'How to control them' => ['You can delete them from your browser settings. If you do, your cart will be emptied and you will need to choose the language again.'],
            ],
            default => [
                'Cancellation policy' => $cancel,
                'Date changes' => $modify,
                'No-show' => $noShow,
                'Refunds' => $refund,
                'By product' => ['Some products have their own conditions (for example, trains or named entry tickets). They are shown on each product page before you pay.'],
                ...$own,
            ],
        };
    }
}
