<?php

declare(strict_types=1);

return [
    'max' => 6,

    'roles' => [
        'sales' => ['lead', 'calificar', 'cotizar', 'enviar', 'convertir'],
        'operations' => ['asignar', 'confirmar_recurso', 'voucher', 'rooming', 'completar_servicio'],
        'finance' => ['pago', 'aplicar_cobro', 'extracto', 'conciliar', 'comprobante'],
        'accounting' => ['comprobante', 'aplicar_cobro', 'extracto', 'conciliar'],
    ],

    'steps' => [
        'lead' => [
            'title' => 'Registra tu primera consulta',
            'hint' => 'Con su nombre, cómo llegó y qué viaje busca.',
            'href' => '/crm/leads/nuevo',
            'help' => 'crm-leads',
            'audit' => [['Lead', ['crear']]],
        ],
        'calificar' => [
            'title' => 'Califícala',
            'hint' => 'Presupuesto, autoridad, necesidad y plazo. Con 50 puntos o más puede avanzar.',
            'href' => '/crm/leads',
            'help' => 'crm-leads',
            'audit' => [['Lead', ['calificar']]],
        ],
        'cotizar' => [
            'title' => 'Arma una cotización',
            'hint' => 'El asistente te lleva por cliente, servicios, precios y condiciones.',
            'href' => '/cotizaciones/nueva',
            'help' => 'cotizaciones-nueva',
            'audit' => [['Cotización', ['crear']]],
        ],
        'enviar' => [
            'title' => 'Envíala al cliente',
            'hint' => 'Le llega con un enlace para revisarla y aceptarla.',
            'href' => '/cotizaciones',
            'help' => 'cotizaciones',
            'audit' => [['Cotización', ['enviar']]],
        ],
        'convertir' => [
            'title' => 'Conviértela en reserva',
            'hint' => 'Cuando el cliente acepta, la reserva hereda servicios, pasajeros y precios.',
            'href' => '/cotizaciones',
            'help' => 'reservas',
            'audit' => [['Cotización', ['convertir']], ['Reserva', ['crear_desde_cotizacion']]],
        ],
        'asignar' => [
            'title' => 'Asigna un guía o un vehículo',
            'hint' => 'Desde el servicio que lo necesita; el sistema avisa si choca con otro.',
            'href' => '/operaciones/asignaciones',
            'help' => 'operaciones-asignaciones',
            'audit' => [['Asignación', ['asignar']]],
        ],
        'confirmar_recurso' => [
            'title' => 'Confirma el recurso asignado',
            'hint' => 'Cuando el guía o el proveedor te confirma que va.',
            'href' => '/operaciones/asignaciones',
            'help' => 'operaciones-asignaciones',
            'audit' => [['Asignación', ['confirmar_recurso']]],
        ],
        'voucher' => [
            'title' => 'Emite un voucher',
            'hint' => 'El documento que el pasajero presenta al proveedor.',
            'href' => '/operaciones/vouchers',
            'help' => 'operaciones-vouchers',
            'audit' => [['Voucher', ['emitir']]],
        ],
        'rooming' => [
            'title' => 'Envía una lista de habitaciones al hotel',
            'hint' => 'Habitaciones y pasajeros de la reserva, con acuse del hotel.',
            'href' => '/operaciones/rooming',
            'help' => 'operaciones-rooming',
            'audit' => [['Rooming list', ['enviar_hotel', 'descargar_pdf']]],
        ],
        'completar_servicio' => [
            'title' => 'Completa un servicio',
            'hint' => 'Al terminar, con su evidencia si la orden la pide.',
            'href' => '/operaciones/ordenes',
            'help' => 'operaciones-ordenes',
            'audit' => [['Servicio', ['completar']]],
        ],
        'pago' => [
            'title' => 'Registra un pago',
            'hint' => 'Con su medio de cobro y la constancia.',
            'href' => '/finanzas/pagos',
            'help' => 'finanzas-pagos',
            'audit' => [['Pago', ['registrar']]],
        ],
        'aplicar_cobro' => [
            'title' => 'Aplica un cobro a su cuenta',
            'hint' => 'Así la cuenta por cobrar baja su saldo.',
            'href' => '/finanzas/cobros',
            'help' => 'finanzas-cobros',
            'audit' => [['Cuenta por cobrar', ['aplicar']]],
        ],
        'extracto' => [
            'title' => 'Importa un extracto bancario',
            'hint' => 'El archivo del banco con los movimientos del periodo.',
            'href' => '/finanzas/conciliacion',
            'help' => 'finanzas-conciliacion',
            'audit' => [['Conciliación', ['importar']]],
        ],
        'conciliar' => [
            'title' => 'Confirma una conciliación',
            'hint' => 'Cruza un movimiento del banco con su cobro o pago.',
            'href' => '/finanzas/conciliacion',
            'help' => 'finanzas-conciliacion',
            'audit' => [['Conciliación', ['confirmar_match']]],
        ],
        'comprobante' => [
            'title' => 'Emite un comprobante',
            'hint' => 'Factura o boleta electrónica de una venta.',
            'href' => '/finanzas/facturacion',
            'help' => 'finanzas-facturacion',
            'audit' => [['Comprobante', ['emitir']]],
        ],
    ],
];
