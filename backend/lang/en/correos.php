<?php

return [
    'saludo' => 'Hello :name,',
    'reserva' => [
        'pie' => 'Booking :code',
        'modificada' => [
            'asunto' => 'Your booking was changed',
            'texto' => 'We recorded this change to your trip :title: :change.',
            'cargo' => ' The new charge is :amount.',
            'saldo' => ' You have a credit of :amount.',
        ],
        'fecha' => [
            'asunto' => 'Your trip dates changed',
            'texto' => 'Your trip :title now runs from :from to :to.',
            'diferencia' => ' The fare difference is :amount.',
        ],
        'cancelada' => [
            'asunto' => 'Your booking was cancelled',
            'texto' => 'We cancelled your trip :title.',
            'reembolso' => ' We will refund :amount within 7 to 15 business days.',
        ],
    ],
    'pasajero' => [
        'asunto' => 'Your trip :code · :agency',
        'texto' => "Hello :name,\n\nHere is your link to see trip :code with :agency: itinerary, vouchers, notices and contacts.\n\n:link\n\nIt expires in :minutes minutes and works only once. If you did not request it, ignore this email.",
    ],
    'portal_cliente' => [
        'asunto' => 'Your customer portal · :agency',
        'texto' => "Hello :name,\n\n:agency gave you access to your customer portal. There you will see your proposals, trips, payments and documents.\n\nCreate your password here (the link expires in :hours hours):\n:link\n\nWe will never send you your password by email.",
    ],
    'cotizacion' => [
        'asunto' => 'Quote :code · :agency',
        'asunto_corto' => 'Quote :code',
        'total' => 'Total: :total',
        'vigencia' => 'Valid until: :date',
        'enlace' => 'See the proposal: :url',
    ],
    'pedido' => [
        'asunto' => 'Complete the payment for your order :code · :agency',
        'texto' => 'Hello :name,'."\n\n".'Your order :code with :agency is ready for payment.',
        'enlace' => "Pay here by card, bank transfer, Yape or Plin:\n:link\n\nThe link expires on :date.",
    ],
    'comprobante' => [
        'asunto' => 'Electronic receipt :number · :agency',
        'texto' => "Hello :name,\n\nHere is your electronic receipt :number for :amount.\n:words\n\n:description\n\nYou can also find it in your customer portal.\n:agency",
    ],
    'cuenta' => [
        'asunto' => 'Confirm your email · :agency',
        'texto' => "Hello :name,\n\nThank you for creating your account with :agency. Confirm your email here:\n:link\n\nWith your account you see your bookings, vouchers and payments in one place.",
    ],
    'boletin' => [
        'asunto' => 'Confirm your subscription · :agency',
        'hola' => 'Hello',
        'texto' => ",\n\nConfirm that you want to receive deals and news from :agency:\n:confirm\n\nIf it was not you, ignore this email. You can unsubscribe at any time:\n:leave",
    ],
    'voucher' => [
        'emitido_asunto' => 'Your voucher :code · :agency',
        'actualizado_asunto' => 'We updated your voucher :code · :agency',
        'emitido' => 'Your voucher is ready',
        'actualizado' => 'We updated your voucher',
        'linea' => ':service · :date · :pax pax · booking :reservation',
        'motivo' => 'Reason: :reason',
        'cierre' => 'You can find it in your portal and in the app with the QR code.',
    ],
    'link_pago' => [
        'asunto' => 'Payment link :code · :agency',
        'texto' => 'Hello :name, you can pay :amount at this secure link: :url . It expires on :date.',
    ],
    'vale' => [
        'asunto' => 'You have a gift card from :agency',
        'texto' => 'Hello :name, you received a gift card for :amount. Redemption code: :code. It expires on :date.',
        'mensaje' => ' Message: :message',
    ],
];
