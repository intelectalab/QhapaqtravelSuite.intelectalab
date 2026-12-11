<?php

declare(strict_types=1);

return [
    [
        'slug' => 'catalogo-productos-asistente',
        'audience' => 'agency',
        'module' => 'Catálogo turístico',
        'screen' => '/catalogo/productos/nuevo',
        'title' => 'Asistente de producto',
        'summary' => 'El panel lateral de 10 pasos para crear un producto en borrador o editar uno existente: definición, categoría, destino, componentes, itinerario, tarifas, temporadas, disponibilidad, contenido y publicación.',
        'steps' => [
            ['title' => 'Definir y categorizar', 'text' => 'En «Definir» escribe el nombre, el tipo y la duración. En «Categorizar» elige la categoría y la subcategoría con las que se filtra el catálogo y se arma el sitio web.'],
            ['title' => 'Destino y componentes', 'text' => 'Elige el destino principal; si no existe, créalo sin salir del paso. En «Componentes» suma los servicios de tus proveedores con su cantidad: el costo por persona sale de esos servicios.'],
            ['title' => 'Itinerario', 'text' => 'Arma el programa día por día con sus actividades. Es lo que ve el cliente en la propuesta, en el sitio y en el voucher.'],
            ['title' => 'Tarifas y temporadas', 'text' => 'Agrega las tarifas por canal, segmento y tipo de pasajero con su costo y precio, y asocia las temporadas que suben o bajan el precio en ciertas fechas. Si el precio queda por debajo del costo, el panel te avisa al guardar.'],
            ['title' => 'Disponibilidad y contenido', 'text' => 'Elige el modelo de disponibilidad (sin control, cupos, salidas, por proveedor y otros) y completa fotos, descripción, qué incluye y los requisitos del viaje.'],
            ['title' => 'Publicar', 'text' => 'Revisa el resumen y elige los canales donde se venderá. Al crear, «Crear producto en borrador» guarda todo de una vez; el producto pasa a la venta después de la revisión y el checklist de activación de la ficha.'],
        ],
        'faqs' => [
            ['question' => '¿Se guarda algo al pulsar «Siguiente»?', 'answer' => 'Al crear, no: todo se guarda al final con «Crear producto en borrador». Al editar, cada paso se guarda al pasar al siguiente.'],
            ['question' => '¿Puedo volver a un paso anterior?', 'answer' => 'Sí. Los círculos de arriba te llevan a cualquier paso ya alcanzado sin perder lo escrito.'],
            ['question' => '¿Por qué no aparece en la tienda en línea?', 'answer' => 'Los canales elegidos quedan solicitados mientras el producto está en borrador. Se publican cuando el producto se activa desde la ficha.'],
        ],
        'keywords' => ['nuevo producto', 'asistente', 'editar producto', 'tarifas', 'componentes', 'itinerario'],
        'roles' => [],
    ],
    [
        'slug' => 'plataforma-agencias-asistente',
        'audience' => 'platform',
        'module' => 'Negocio',
        'screen' => '/plataforma/agencias/nueva',
        'title' => 'Alta de agencia',
        'summary' => 'El panel lateral de 11 pasos para dar de alta una agencia: plan, empresa, país y moneda, sede, administrador, roles, permisos, configuración comercial y financiera, canales y revisión.',
        'steps' => [
            ['title' => 'Agencia, plan y empresa', 'text' => 'Escribe el nombre comercial y el subdominio, elige el plan y cómo empieza («Con prueba gratis» o «Activa y facturando»). Luego completa la razón social, el RUC, el domicilio fiscal, el tipo de negocio y el representante legal.'],
            ['title' => 'País, sede y administrador', 'text' => 'Define país, idioma, moneda base, moneda alterna y zona horaria. Registra la sede principal y la persona que administrará la agencia, con su correo y si debe usar la verificación en dos pasos.'],
            ['title' => 'Roles y permisos', 'text' => 'Marca los roles iniciales que tendrá la agencia y la plantilla de permisos con la que nacen. La agencia puede ajustarlos después desde Administración.'],
            ['title' => 'Configuración comercial y financiera', 'text' => 'Vigencia de cotizaciones, minutos de retención, recargo y descuento máximo; IGV, redondeo, anticipo, tipo de cambio y series de comprobantes. Son los valores con los que empieza la agencia.'],
            ['title' => 'Canales y revisión', 'text' => 'Elige los canales de venta activos y revisa el resumen. «Crear y activar agencia» crea la sede, los roles, la configuración y la invitación del administrador.'],
        ],
        'faqs' => [
            ['question' => '¿Se guarda algo antes del último paso?', 'answer' => 'No. «Siguiente» solo revisa el paso; la agencia se crea al final. Si cierras el panel antes, no queda nada guardado.'],
            ['question' => '¿Por qué no se crea la agencia?', 'answer' => 'El subdominio o el RUC ya los usa otra agencia, o el correo del administrador ya pertenece a un usuario de otra agencia. El panel te lleva al paso con el dato a corregir.'],
        ],
        'keywords' => ['nueva agencia', 'alta de agencia', 'asistente', 'plan', 'subdominio'],
        'roles' => [],
    ],
];
