<?php

declare(strict_types=1);

return [
    [
        'slug' => 'plataforma-landing-rastreadores',
        'audience' => 'platform',
        'module' => 'Negocio',
        'screen' => '/plataforma/marketing-vitrina/rastreadores',
        'title' => 'Buscadores e IA en la landing',
        'summary' => 'Quién puede leer la página de KipuControl: buscadores, asistentes que responden preguntas y rastreadores que entrenan modelos de IA.',
        'steps' => [
            ['title' => 'Revisar quién entra', 'text' => 'La tarjeta «Quién puede leer el sitio» separa tres grupos. Los buscadores y los asistentes que responden preguntas (ChatGPT, Perplexity, Claude) siempre leen las páginas públicas. Pasa el cursor por el ícono de información para ver los nombres de cada rastreador.'],
            ['title' => 'Permitir o bloquear el entrenamiento', 'text' => 'Pulsa el lápiz de «robots.txt de KipuControl» y usa «Permitir rastreadores de entrenamiento de IA». Viene apagado: GPTBot, Google-Extended, CCBot y similares solo pueden leer /llms.txt. Encendido, leen las mismas páginas públicas que los buscadores.'],
            ['title' => 'Ver el resultado', 'text' => 'El cambio se ve al instante en /robots.txt del dominio de KipuControl y queda en la auditoría con quién lo hizo.'],
        ],
        'faqs' => [
            ['question' => '¿Bloquear el entrenamiento nos saca de Google?', 'answer' => 'No. Google Search y Bing usan otros rastreadores, que siguen entrando. Tampoco afecta a las respuestas de ChatGPT o Perplexity, que usan sus rastreadores de búsqueda.'],
            ['question' => '¿Qué páginas quedan siempre cerradas?', 'answer' => 'La consola, los portales, la API, el alta, la bienvenida y las páginas privadas de los sitios de las agencias, como el carrito y el checkout.'],
            ['question' => '¿Afecta a los sitios de las agencias?', 'answer' => 'Sí, porque comparten el mismo robots.txt del dominio de la plataforma. Las páginas privadas de cada sitio siguen cerradas para todos.'],
        ],
        'keywords' => ['robots', 'robots.txt', 'rastreadores', 'gptbot', 'ia', 'entrenamiento', 'seo', 'crawlers'],
        'roles' => [],
    ],
    [
        'slug' => 'plataforma-integraciones-google',
        'audience' => 'platform',
        'module' => 'Operación',
        'screen' => '/plataforma/integraciones/alta-con-google',
        'title' => 'Alta con Google',
        'summary' => 'El botón «Continuar con Google Workspace» de la suscripción: trae el nombre y el correo verificado de la agencia desde su cuenta de Google.',
        'steps' => [
            ['title' => 'Crear el cliente en Google Cloud', 'text' => 'En Google Cloud › APIs y servicios › Credenciales crea un «ID de cliente de OAuth» de tipo aplicación web. En «Orígenes de JavaScript autorizados» y «URI de redirección autorizados» pega los dos valores que muestra esta pantalla.'],
            ['title' => 'Guardar las claves', 'text' => 'Pulsa el lápiz, pega el ID de cliente (termina en .apps.googleusercontent.com) y el secreto, enciende «Mostrar Continuar con Google» y guarda. El secreto se guarda cifrado y nunca se vuelve a mostrar.'],
            ['title' => 'Cómo lo usa la agencia', 'text' => 'En el paso «Tu agencia» de la suscripción aparece el botón. Al volver de Google, el nombre y el correo quedan puestos y el correo no se puede cambiar. La agencia completa su RUC y una contraseña, y el alta queda en la auditoría como «correo verificado con Google».'],
        ],
        'faqs' => [
            ['question' => '¿Qué pasa si no hay claves?', 'answer' => 'El botón no aparece y la suscripción se hace solo con el formulario, como siempre.'],
            ['question' => '¿Por qué igual se pide una contraseña?', 'answer' => 'Porque el inicio de sesión de KipuControl es con correo y contraseña. Google solo confirma que el correo es de quien se suscribe.'],
            ['question' => '¿Qué datos pide a Google?', 'answer' => 'Solo el nombre y el correo, con los permisos básicos «openid email profile». No lee calendario, contactos ni correos.'],
            ['question' => '¿Cuánto dura la vuelta de Google?', 'answer' => 'El ingreso con Google vence a los 10 minutos y el correo verificado vale 30 minutos para terminar el alta. Después hay que volver a pulsar el botón.'],
        ],
        'keywords' => ['google', 'oauth', 'workspace', 'alta', 'suscripcion', 'registro', 'cliente', 'secreto'],
        'roles' => [],
    ],
    [
        'slug' => 'plataforma-blog-idiomas-y-vista-previa',
        'audience' => 'platform',
        'module' => 'Negocio',
        'screen' => '/plataforma/blog/articulo',
        'title' => 'Vista previa e idiomas de un artículo del blog',
        'summary' => 'Cómo revisar un borrador antes de publicarlo y cómo publicar el artículo en inglés y en portugués en los blogs de KipuControl y Rutas Libres.',
        'steps' => [
            ['title' => 'Ver el borrador', 'text' => 'En el editor del artículo pulsa «Vista previa». Se abre una pestaña con el artículo tal como está guardado, aunque siga en borrador. El enlace sirve 30 minutos y lo puedes pasar a quien revisa: no necesita entrar a la consola y los buscadores no lo indexan. Cada enlace que pides queda en la auditoría.'],
            ['title' => 'Traducir', 'text' => 'Debajo del editor, la tarjeta «Idiomas del artículo» muestra el español como idioma principal y una fila para inglés y otra para portugués. Pulsa «Traducir», escribe el título, el resumen y el texto, y guarda. Si dejas el texto vacío se muestra el texto en español con el título y el resumen traducidos.'],
            ['title' => 'Qué ven los lectores y los buscadores', 'text' => 'La traducción usa la misma dirección del artículo con ?lang=en o ?lang=pt y un enlace «Read in English» o «Ler em português» bajo el resumen. Los buscadores reciben los idiomas en hreflang y en el mapa del sitio. Un idioma sin traducir no se anuncia.'],
        ],
        'faqs' => [
            ['question' => '¿La traducción cambia el artículo en español?', 'answer' => 'No. Se guarda aparte. La categoría, la portada, los tours enlazados y el estado son los del artículo en español: la traducción se publica cuando se publica el artículo.'],
            ['question' => '¿Qué pasa cuando vence el enlace de vista previa?', 'answer' => 'La página avisa que ya no está disponible. Pulsa «Vista previa» otra vez para pedir uno nuevo.'],
            ['question' => '¿Dónde están las páginas por categoría y por destino?', 'answer' => 'El blog de KipuControl tiene una página por categoría en /software/blog/categoria/… y el de Rutas Libres una por ciudad en /blog/destino/…. Las dos entran en el mapa del sitio. Una búsqueda o dos filtros a la vez no se indexan y apuntan a la página sin filtros.'],
        ],
        'keywords' => ['blog', 'vista previa', 'borrador', 'traduccion', 'ingles', 'portugues', 'hreflang', 'idiomas', 'sitemap'],
        'roles' => [],
    ],
];
