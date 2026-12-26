<?php

declare(strict_types=1);

return [
    [
        'slug' => 'plataforma-integraciones-certificados',
        'audience' => 'platform',
        'module' => 'Operación',
        'screen' => '/plataforma/integraciones/certificados',
        'title' => 'Certificados de subdominios y dominios propios',
        'summary' => 'El emisor que firma los certificados de los dominios propios de las agencias y el certificado comodín de sus subdominios en {producto}.',
        'steps' => [
            ['title' => 'Configurar el emisor', 'text' => 'Pulsa «Editar», elige el emisor (Let\'s Encrypt por defecto) y escribe el correo de la cuenta: el emisor escribe ahí si algo cambia. La cuenta se registra sola con el primer certificado. «Probar» revisa que el emisor responda y que el servidor pueda guardar los desafíos y los certificados.'],
            ['title' => 'Renovación del comodín', 'text' => 'Los subdominios de las agencias usan un solo certificado comodín, que solo se valida por DNS. Elige «Manual guiada» y escribe quién lo renueva, o «Automática por la API del DNS» con el proveedor. En el servidor se emite con deploy/certificado-comodin.sh.'],
            ['title' => 'Avisos de vencimiento', 'text' => 'Cada día a las 07:00 se revisa el comodín y los certificados de los dominios propios. Si alguno falló o vence dentro de los días configurados (14 por defecto), aparece en «Requieren atención» y en la campana.'],
            ['title' => 'Subdominios reservados', 'text' => 'www, api, app, admin, cdn, mail, static y los demás de la lista no se pueden usar como subdominio de una agencia. La lista se cambia en el servidor con SITES_RESERVED_SUBDOMAINS.'],
        ],
        'faqs' => [
            ['question' => '¿Por qué un dominio propio quedó con el certificado fallido?', 'answer' => 'Casi siempre porque el dominio aún no apunta al servidor o hay un registro AAAA viejo. El motivo exacto sale en «Requieren atención»; cuando la agencia lo corrige, puede pulsar «Reintentar certificado» en Canales › Dominio y buscadores.'],
            ['question' => '¿Hay que recargar Nginx al emitir un certificado de agencia?', 'answer' => 'No. Cada certificado se lee al conectarse; solo el comodín recarga Nginx cuando se renueva.'],
        ],
        'keywords' => ['certificado', 'ssl', 'tls', 'acme', 'lets encrypt', 'comodin', 'wildcard', 'subdominio', 'dominio propio'],
        'roles' => [],
    ],
];
