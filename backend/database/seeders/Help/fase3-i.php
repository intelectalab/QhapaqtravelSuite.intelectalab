<?php

declare(strict_types=1);

return [
    [
        'slug' => 'cotizaciones-hoteles-externos',
        'audience' => 'agency',
        'module' => 'Ventas',
        'screen' => '/cotizaciones',
        'title' => 'Hoteles de proveedores externos en la cotización',
        'summary' => 'Busca hoteles que tu agencia no tiene contratados en el banco de camas conectado a {producto} y súmalos a la cotización con tu margen.',
        'steps' => [
            ['title' => 'Buscar disponibilidad', 'text' => 'En la ficha de la cotización abre «Aéreo y hotel», elige «Hotel» y escribe el destino (Cusco, Lima, Arequipa, Puno, Iquitos y más, o el código de destino del proveedor), las fechas, los pasajeros y las habitaciones. Los resultados salen ordenados por precio y solo en dólares o soles.'],
            ['title' => 'Entender el precio', 'text' => 'Cada hotel muestra la tarifa neta del proveedor, el margen de la agencia y el precio de venta en la moneda de la cotización. Si el proveedor cobra en otra moneda, se usa el tipo de cambio de la cotización en dólares o el último de Tesorería en una cotización en soles, y queda guardado en la oferta. El ícono de información muestra el cálculo y las penalidades de anulación con sus fechas.'],
            ['title' => 'Cambiar el margen', 'text' => 'El margen viene de Configuración › Políticas comerciales (15 % por defecto). Puedes cambiarlo para esta búsqueda antes de agregar el hotel; el cambio queda en la auditoría de la cotización.'],
            ['title' => 'Retener y convertir', 'text' => 'El banco de camas no retiene el precio: «Retener» lo revalida con el proveedor y, si cambió, actualiza la tarifa neta y el precio de venta. Al convertir en reserva se confirma con el proveedor y su localizador queda en el servicio de la reserva, con el costo neto que alimenta la rentabilidad.'],
            ['title' => 'Anular', 'text' => 'Al cancelar la reserva o solo ese servicio, {producto} anula también con el proveedor. La ventana de anulación muestra la penalidad que corresponde hoy; si el proveedor la cobra, queda como cuenta por pagar del proveedor vinculado. Si el proveedor no responde, la reserva no se cancela y puedes reintentar.'],
        ],
        'faqs' => [
            ['question' => '¿Por qué no aparece «Hotel»?', 'answer' => 'Porque {producto} todavía no tiene un banco de camas conectado o tu plan no incluye las ofertas de aéreo y hotel. Las búsquedas de aéreo, autos y seguros siguen sin proveedor real.'],
            ['question' => '¿Qué pasa si el tipo de cambio no está registrado?', 'answer' => 'La búsqueda avisa que falta el tipo de cambio del dólar. Regístralo en Tesorería y vuelve a buscar.'],
        ],
        'keywords' => ['hotelbeds', 'banco de camas', 'bed bank', 'hotel externo', 'tarifa neta', 'margen', 'tipo de cambio', 'penalidad'],
        'roles' => [],
    ],
    [
        'slug' => 'finanzas-proveedores-externos',
        'audience' => 'agency',
        'module' => 'Finanzas',
        'screen' => '/finanzas/proveedores/terceros',
        'title' => 'Conciliación con proveedores externos',
        'summary' => 'Compara el costo de cada reserva hecha con el banco de camas con lo que confirma el proveedor y su cuenta por pagar.',
        'steps' => [
            ['title' => 'Vincular el proveedor', 'text' => 'En Configuración › Políticas comerciales elige el proveedor del catálogo que representa al banco de camas. Con el proveedor vinculado, cada reserva emitida genera su cuenta por pagar con la tarifa neta en la moneda del proveedor. Sin vincularlo, la reserva se emite pero queda «Sin proveedor vinculado».'],
            ['title' => 'Revisar la conciliación', 'text' => 'En Cuentas por pagar › Proveedores externos cada reserva muestra el costo neto, la venta con su margen, la cuenta por pagar y su estado: por conciliar, conciliada, con diferencia o sin proveedor vinculado. Las tarjetas de arriba filtran por estado.'],
            ['title' => 'Conciliar', 'text' => 'La conciliación corre sola cada día a las 05:20. «Conciliar ahora» consulta al proveedor en el momento: si el monto que confirma coincide con el costo y la cuenta por pagar, queda conciliada; si no, queda con diferencia y muestra el monto del proveedor.'],
            ['title' => 'Aceptar el monto del proveedor', 'text' => '«Aceptar monto» actualiza el costo del servicio y su cuenta por pagar con lo que confirma el proveedor, y deja la reserva conciliada. No se puede si la cuenta por pagar ya tiene pagos o está programada. Queda en la auditoría.'],
        ],
        'faqs' => [
            ['question' => '¿Qué pasa con una reserva anulada?', 'answer' => 'Sale de la conciliación con su penalidad, si la hubo, registrada como costo adicional del proveedor vinculado.'],
        ],
        'keywords' => ['conciliacion', 'banco de camas', 'hotelbeds', 'cuenta por pagar', 'diferencia', 'proveedor externo'],
        'roles' => [],
    ],
    [
        'slug' => 'plataforma-integraciones-inventario',
        'audience' => 'platform',
        'module' => 'Operación',
        'screen' => '/plataforma/integraciones/inventario-de-terceros',
        'title' => 'Inventario de terceros',
        'summary' => 'La cuenta de {producto} con el banco de camas (Hotelbeds APItude) que usan las agencias para cotizar hoteles no contratados.',
        'steps' => [
            ['title' => 'Guardar las claves', 'text' => 'Pulsa el lápiz, elige el entorno (pruebas o producción) y pega la clave de la API y el secreto de developer.hotelbeds.com. Antes de guardar, {producto} consulta el estado del servicio con esas claves; si el proveedor las rechaza, no se guardan. Se guardan cifradas y nunca se vuelven a mostrar.'],
            ['title' => 'Probar', 'text' => '«Probar» vuelve a consultar el estado del servicio sin crear reservas y deja la fecha y el resultado en la tarjeta.'],
            ['title' => 'Activar en el servidor', 'text' => 'Las agencias ven los hoteles externos cuando el servidor usa este proveedor (TRAVEL_INVENTORY_PROVIDER=hotelbeds) y las claves están guardadas. Mientras tanto la tarjeta avisa que se usa el inventario de prueba.'],
        ],
        'faqs' => [
            ['question' => '¿Cada agencia necesita su propia cuenta?', 'answer' => 'No. Una sola cuenta de {producto} atiende a todas; cada agencia aplica su margen y vincula su propio proveedor para las cuentas por pagar.'],
            ['question' => '¿Qué se envía al proveedor?', 'answer' => 'Destino, fechas y ocupación al buscar, y el titular y la referencia de la cotización al confirmar. Nada más de la agencia.'],
        ],
        'keywords' => ['hotelbeds', 'apitude', 'banco de camas', 'inventario', 'claves', 'integracion'],
        'roles' => [],
    ],
];
