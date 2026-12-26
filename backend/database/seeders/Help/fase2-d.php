<?php

declare(strict_types=1);

return [
    [
        'slug' => 'operaciones-hoja-de-ruta',
        'audience' => 'agency',
        'module' => 'Operaciones',
        'screen' => '/operaciones/salidas-compartidas',
        'title' => 'Hoja de ruta y lista de recojo',
        'summary' => 'Un PDF por salida para el conductor y el guía: el recorrido del día con los pasajeros agrupados por hotel y ordenados por hora de recojo.',
        'steps' => [
            ['title' => 'Dónde se genera', 'text' => 'En una salida compartida, «Hoja de ruta» arriba a la derecha. En una orden operativa, el ícono de descarga de cada asignación: si el servicio es privado sale su propia hoja; si pertenece a una salida compartida, sale la hoja de toda la salida.'],
            ['title' => 'Qué trae la cabecera', 'text' => 'Servicio, fecha, hora de inicio, vehículo con placa y asientos, conductor y guía con su teléfono, total de pasajeros, paradas y el teléfono de emergencias de la agencia (Configuración › General). Si los pasajeros superan los asientos del vehículo, la hoja lo avisa.'],
            ['title' => 'Cómo se arma la lista de recojo', 'text' => 'Cada reserva se recoge en el punto que fijó operaciones; si no hay, en el que indicó el cliente al comprar en el sitio; si no, en el hotel donde duerme esa noche según su lista de habitaciones o su alojamiento; y si tampoco hay, en el punto de encuentro de la salida. Un mismo hotel aparece una sola vez con todas sus reservas, el total de pasajeros que suben ahí y una casilla para marcar a cada uno en papel.'],
            ['title' => 'Cambiar el punto o la hora', 'text' => 'En la pestaña «Reservas» de la salida o en la asignación de la orden, el botón «Recojo» fija hotel, dirección y hora para esa reserva. Déjalo vacío para volver a la regla automática. Sin hora, se usa la del servicio. Cada cambio queda en el historial.'],
            ['title' => 'Atención especial', 'text' => 'Si un pasajero tiene una indicación de alimentación o cuidado registrada, la hoja muestra «Atención» junto a su nombre sin imprimir cuál es. El guía la consulta en la app.'],
        ],
        'faqs' => [
            ['question' => '¿La ve el guía en la app?', 'answer' => 'Sí. En una salida compartida, la app muestra las reservas en el orden de recojo con el punto y la hora de cada una.'],
            ['question' => '¿Por qué la hoja no cambió después de editar un recojo?', 'answer' => 'Se vuelve a generar sola con los datos actuales cada vez que la descargas; si no cambió nada, se descarga la misma versión.'],
        ],
        'keywords' => ['hoja de ruta', 'lista de recojo', 'pickup', 'chofer', 'conductor', 'hotel', 'recojo'],
        'roles' => [],
    ],
];
