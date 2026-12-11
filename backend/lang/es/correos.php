<?php

return [
    'saludo' => 'Hola, :name:',
    'reserva' => [
        'pie' => 'Reserva :code',
        'modificada' => [
            'asunto' => 'Tu reserva fue modificada',
            'texto' => 'Registramos este cambio en tu viaje :title: :change.',
            'cargo' => ' El nuevo cargo es :amount.',
            'saldo' => ' Tienes un saldo a favor de :amount.',
        ],
        'fecha' => [
            'asunto' => 'Tu viaje cambió de fecha',
            'texto' => 'Tu viaje :title ahora es del :from al :to.',
            'diferencia' => ' La diferencia de tarifa es :amount.',
        ],
        'cancelada' => [
            'asunto' => 'Tu reserva fue cancelada',
            'texto' => 'Cancelamos tu viaje :title.',
            'reembolso' => ' Te reembolsaremos :amount en 7 a 15 días hábiles.',
        ],
    ],
    'pasajero' => [
        'asunto' => 'Tu viaje :code · :agency',
        'texto' => "Hola :name:\n\nEste es tu enlace para ver el viaje :code con :agency: itinerario, vouchers, avisos y contactos.\n\n:link\n\nVence en :minutes minutos y sirve una sola vez. Si no lo pediste, ignora este correo.",
    ],
    'portal_cliente' => [
        'asunto' => 'Tu portal de cliente · :agency',
        'texto' => "Hola :name:\n\n:agency te dio acceso a tu portal de cliente. Ahí verás tus propuestas, tus viajes, tus pagos y tus documentos.\n\nCrea tu contraseña aquí (el enlace vence en :hours horas):\n:link\n\nNunca te enviaremos tu contraseña por correo.",
    ],
    'cotizacion' => [
        'asunto' => 'Cotización :code · :agency',
        'asunto_corto' => 'Cotización :code',
        'total' => 'Total: :total',
        'vigencia' => 'Válida hasta: :date',
        'enlace' => 'Ver la propuesta: :url',
    ],
    'pedido' => [
        'asunto' => 'Completa el pago de tu pedido :code · :agency',
        'texto' => 'Hola :name:'."\n\n".'Tu pedido :code con :agency está listo para el pago.',
        'enlace' => "Paga aquí con tarjeta, transferencia, Yape o Plin:\n:link\n\nEl enlace vence el :date.",
    ],
    'comprobante' => [
        'asunto' => 'Comprobante electrónico :number · :agency',
        'texto' => "Hola, :name:\n\nTe enviamos tu comprobante electrónico :number por :amount.\n:words\n\n:description\n\nTambién lo encuentras en tu portal de cliente.\n:agency",
    ],
    'cuenta' => [
        'asunto' => 'Confirma tu correo · :agency',
        'texto' => "Hola :name:\n\nGracias por crear tu cuenta en :agency. Confirma tu correo aquí:\n:link\n\nCon tu cuenta ves tus reservas, tus vouchers y tus pagos en un solo lugar.",
    ],
    'boletin' => [
        'asunto' => 'Confirma tu suscripción · :agency',
        'hola' => 'Hola',
        'texto' => ":\n\nConfirma que quieres recibir ofertas y novedades de :agency:\n:confirm\n\nSi no fuiste tú, ignora este correo. Puedes darte de baja cuando quieras:\n:leave",
    ],
    'voucher' => [
        'emitido_asunto' => 'Tu voucher :code · :agency',
        'actualizado_asunto' => 'Actualizamos tu voucher :code · :agency',
        'emitido' => 'Ya está listo tu voucher',
        'actualizado' => 'Actualizamos tu voucher',
        'linea' => ':service · :date · :pax pax · reserva :reservation',
        'motivo' => 'Motivo: :reason',
        'cierre' => 'Lo encuentras en tu portal y en la app con el código QR.',
    ],
    'link_pago' => [
        'asunto' => 'Link de pago :code · :agency',
        'texto' => 'Hola :name, puedes pagar :amount en este enlace seguro: :url . Vence el :date.',
    ],
    'vale' => [
        'asunto' => 'Tienes un vale de regalo de :agency',
        'texto' => 'Hola :name, recibiste un vale por :amount. Código de canje: :code. Vence el :date.',
        'mensaje' => ' Mensaje: :message',
    ],
];
