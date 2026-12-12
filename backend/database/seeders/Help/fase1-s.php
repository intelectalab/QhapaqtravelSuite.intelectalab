<?php

declare(strict_types=1);

return [
    [
        'slug' => 'operaciones-salidas-compartidas',
        'audience' => 'agency',
        'module' => 'Operaciones',
        'screen' => '/operaciones/salidas-compartidas',
        'title' => 'Salidas compartidas',
        'summary' => 'Un tour o traslado compartido reúne varias reservas en una sola salida: un vehículo, un guía, un conductor y una lista de pasajeros.',
        'steps' => [
            ['title' => 'Cómo se forma una salida', 'text' => 'Cuando una reserva confirmada tiene un tour o traslado de un producto con modalidad Compartido, al crearse su orden operativa el servicio se une a la salida abierta del mismo producto, fecha, hora e idioma. Si no hay una abierta o ya no le quedan asientos, se crea una salida nueva con el código SAL. Los servicios de productos privados se asignan como siempre, uno por reserva.'],
            ['title' => 'Revisar la lista', 'text' => 'La tabla muestra cada salida con su hora, sus pasajeros frente a los asientos del vehículo, sus reservas y sus recursos. Las tarjetas de arriba filtran las de hoy, las que no tienen recursos, las que superan el aforo y las que no llegan al mínimo de pasajeros del producto. Pulsa el nombre para abrir la salida.'],
            ['title' => 'Asignar guía, conductor y vehículo', 'text' => 'En la salida, «Asignar recursos» elige guía, conductor y vehículo una sola vez y todas las reservas los heredan. Se revisan los cruces de horario, la vigencia de licencias y SOAT, los idiomas del grupo y los pasajeros por guía. Si el grupo no entra en el vehículo, el sistema avisa sin bloquear y ofrece vehículos con asientos suficientes o dividir la salida; para guardar con avisos marca «Asumo las advertencias».'],
            ['title' => 'Lista única de pasajeros', 'text' => 'La pestaña «Lista de pasajeros» junta a los pasajeros de todas las reservas con su reserva, tipo, nacionalidad, dieta y la hora de su check-in. En la app, el guía o el conductor ven una sola tarjeta por salida y, desde ella, cada reserva con sus pasajeros.'],
            ['title' => 'Dividir, mover o dejar como privado', 'text' => '«Dividir» pasa las reservas que elijas a una salida nueva del mismo tour, fecha y hora, para asignarle otro vehículo. En la pestaña «Reservas», «Mover o desenganchar» lleva una reserva a otra salida del mismo día o la deja como servicio privado; una reserva privada ya no vuelve a unirse sola.'],
            ['title' => 'Editar o cerrar la salida', 'text' => '«Editar» cambia el mínimo de pasajeros, el idioma, el punto de encuentro, las notas y, con permiso de rentabilidad, el costo compartido. Cerrarla hace que las nuevas reservas formen otra salida. Cada cambio queda en el historial.'],
        ],
        'faqs' => [
            ['question' => '¿Cómo se reparte el costo en la rentabilidad?', 'answer' => 'El costo compartido de la salida (vehículo y guía de todo el grupo) se reparte entre las reservas según sus pasajeros. Por ejemplo, S/ 1 800 entre reservas de 4, 8, 4 y 2 pasajeros suma S/ 400, S/ 800, S/ 400 y S/ 200 al costo de cada una.'],
            ['question' => '¿Qué pasa si la salida no llega al mínimo?', 'answer' => 'Antes de la hora de corte (48 horas por defecto) operaciones y gerencia reciben un aviso en la campana, una sola vez por salida, para decidir si se opera, se fusiona con otra o se reprograma.'],
            ['question' => '¿Puedo apagar la conformación automática?', 'answer' => 'Sí. En Configuración › Parámetros operativos, «Unir solas las reservas a su salida» y «Separar las salidas por idioma» vienen encendidos; ahí también cambias la hora de corte del mínimo.'],
            ['question' => '¿Qué pasa si una reserva se cancela o cambia de fecha?', 'answer' => 'Sale de la salida y los asientos se liberan. Si cambia de fecha u hora, se une a la salida que corresponda a su nuevo horario.'],
        ],
        'keywords' => ['salida compartida', 'tour compartido', 'pool', 'aforo', 'mínimo de pasajeros', 'dividir salida', 'lista de pasajeros'],
        'roles' => [],
    ],
];
