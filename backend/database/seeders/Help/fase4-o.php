<?php

declare(strict_types=1);

return [
    [
        'slug' => 'operaciones-viaticos',
        'audience' => 'agency',
        'module' => 'Operaciones',
        'screen' => '/operaciones/viaticos',
        'title' => 'Viáticos de guías',
        'summary' => 'El efectivo que el guía recibe para pagar en destino, los gastos que rinde con su comprobante y el vuelto o reembolso al cerrar.',
        'steps' => [
            ['title' => 'Entregar un viático', 'text' => 'Finanzas pulsa «Entregar viático», elige al guía, la orden o la salida compartida, la caja o cuenta de la que sale el dinero, el monto y para qué es. Sale como egreso de Tesorería («Viático entregado») y el saldo de la caja baja en ese momento.'],
            ['title' => 'Avisos antes de entregar', 'text' => 'Se avisa si el guía está de vacaciones, si no está asignado a esa orden o salida, si ya tiene viáticos sin rendir o si el monto supera el tope sobre el costo previsto en efectivo (100 % por defecto, en Configuración › Operaciones). Para entregar igual hay que marcar «Lo revisé, entregar igual», y los avisos quedan guardados en el viático.'],
            ['title' => 'Registrar los gastos', 'text' => 'En la ficha del viático, «Registrar gasto» pide la categoría (entradas, alimentación, movilidad, propinas…), el monto, la fecha y, si hay, el comprobante con su serie y la foto. La foto queda como evidencia de la orden. El guía también los registra desde la app, aunque no tenga señal.'],
            ['title' => 'Cerrar la rendición', 'text' => '«Cerrar rendición» compara lo entregado con lo gastado. Si sobra, el guía devuelve el vuelto y entra a la caja que elijas; si gastó de más, sale un reembolso. Si cuadra, no hay movimiento. Después ya no se registran gastos.'],
            ['title' => 'Anular un viático', 'text' => 'Si el dinero no llegó a salir o volvió completo, «Anular» pide un motivo y anula el egreso de Tesorería. Solo se puede mientras no tenga gastos.'],
            ['title' => 'Seguir lo que falta rendir', 'text' => 'Las tarjetas muestran lo que está en manos de los guías, los viáticos cuyo servicio ya pasó y los que gastaron de más. La vista «Por guía» suma lo pendiente de cada uno.'],
        ],
        'faqs' => [
            ['question' => '¿Los gastos son movimientos de Tesorería?', 'answer' => 'No. Solo la entrega, el vuelto y el reembolso mueven caja. Los gastos explican a dónde fue el efectivo y se suman al costo de la reserva en Rentabilidad.'],
            ['question' => '¿Puedo cambiar el monto entregado?', 'answer' => 'No. Si el guía necesita más efectivo, entrega otro viático; si se entregó de más, el vuelto vuelve al cerrar la rendición.'],
            ['question' => '¿Por qué los viáticos suben el costo de la reserva?', 'answer' => 'Porque son pagos reales del viaje. En una salida compartida se reparten por pasajero entre sus reservas. Si esos pagos ya están en el costo de los servicios, apaga «Viáticos rendidos en el costo de la reserva» en Configuración › Operaciones para no contarlos dos veces.'],
            ['question' => '¿Quién hace cada cosa?', 'answer' => 'Entregar, cerrar y anular son de quien maneja Tesorería. Operaciones ve los viáticos, edita su propósito y registra o retira gastos.'],
        ],
        'keywords' => ['viático', 'efectivo', 'rendición', 'vuelto', 'reembolso', 'guía', 'caja chica'],
        'roles' => [],
    ],
];
