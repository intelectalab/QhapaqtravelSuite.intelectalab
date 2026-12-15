<?php

declare(strict_types=1);

require __DIR__.'/stubs.php';

$plugin = dirname(__DIR__).'/rutamatriz/includes';

foreach (['connection', 'api', 'sync', 'attributes', 'embed', 'verification'] as $name) {
    require $plugin."/class-rutamatriz-{$name}.php";
}

$results = ['ok' => 0, 'fail' => []];

function check(string $name, callable $test): void
{
    global $results;
    WpStub::reset();

    try {
        $test();
        $results['ok']++;
    } catch (Throwable $error) {
        $results['fail'][] = "{$name}: {$error->getMessage()}";
    }
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(trim($what.' esperaba '.var_export($expected, true).' y llegó '.var_export($actual, true)));
    }
}

function has(string $needle, string $haystack): void
{
    if (! str_contains($haystack, $needle)) {
        throw new RuntimeException("no encontré «{$needle}» en «{$haystack}»");
    }
}

function lacks(string $needle, string $haystack): void
{
    if (str_contains($haystack, $needle)) {
        throw new RuntimeException("no debía aparecer «{$needle}» en «{$haystack}»");
    }
}

function code_for(string $api): string
{
    return 'wpk1.'.rtrim(strtr(base64_encode($api), '+/', '-_'), '=').'.'.str_repeat('a', 36).'Z9x7';
}

function reply(int $status, array $body): array
{
    return ['response' => ['code' => $status], 'body' => json_encode($body)];
}

function connected_data(array $defaults = []): array
{
    return [
        'product' => 'RutaMatriz',
        'agency' => 'Andes Horizonte',
        'public_key' => 'pk_live_andes_x1',
        'script' => 'https://app.rutamatriz.com/widget/v1/kipucontrol-widget.js',
        'button_script' => 'https://app.rutamatriz.com/widget/v1/kipucontrol.js',
        'host' => 'https://andes.rutamatriz.com',
        'defaults' => $defaults + ['product' => 'CUS-MP-01', 'mode' => 'producto', 'lang' => 'es', 'currency' => 'USD', 'theme' => '#0a3a73', 'radius' => 12, 'reviews' => true, 'method' => 'webcomponent'],
        'products' => [['code' => 'CUS-MP-01', 'name' => 'Machu Picchu full day']],
        'categories' => ['Aventura'],
        'domain' => ['domain' => 'blog.andeshorizonte.pe', 'status' => 'pendiente', 'token' => 'kipucontrol-verify=ab12cd34', 'verified_at' => null],
    ];
}

check('lee la clave con la dirección de la API', function () {
    $parsed = Rutamatriz_Connection::parse(code_for('https://api.rutamatriz.com/api/v1/'));
    same('https://api.rutamatriz.com/api/v1', $parsed['api'] ?? null);
    same('Z9x7', $parsed['hint'] ?? null);
});

check('rechaza claves mal formadas o con API sin https fuera de desarrollo', function () {
    same(null, Rutamatriz_Connection::parse('pk_live_andes_x1'));
    same(null, Rutamatriz_Connection::parse('wpk1.xxx.corta'));
    same(null, Rutamatriz_Connection::parse(code_for('http://api.rutamatriz.com/api/v1')));
    same('http://localhost:8200/api/v1', Rutamatriz_Connection::parse(code_for('http://localhost:8200/api/v1'))['api'] ?? null);
});

check('sin conexión no muestra nada al visitante y avisa al administrador', function () {
    same('', Rutamatriz_Embed::build([], [], false)['html']);
    has('no está conectado', Rutamatriz_Embed::build([], [], true)['html']);
});

check('web component con los valores de la cuenta y el host del sitio de la agencia', function () {
    $embed = Rutamatriz_Embed::build([], connected_data(), false);
    has('<kipucontrol-booking key="pk_live_andes_x1" product="CUS-MP-01" lang="es" currency="USD" theme="#0A3A73" radius="12" reviews="1" host="https://andes.rutamatriz.com">', $embed['html']);
    same([['handle' => 'rutamatriz-widget', 'src' => 'https://app.rutamatriz.com/widget/v1/kipucontrol-widget.js', 'module' => true, 'data' => []]], $embed['scripts']);
});

check('el shortcode en español elige catálogo por categoría', function () {
    $input = Rutamatriz_Attributes::from_shortcode(['categoria' => 'Aventura', 'idioma' => 'en']);
    $html = Rutamatriz_Embed::build($input, connected_data(), false)['html'];
    has('<kipucontrol-catalog key="pk_live_andes_x1" category="Aventura" lang="en"', $html);
    lacks('product=', $html);
});

check('iframe y enlace llevan la marca para propagar los utm', function () {
    $iframe = Rutamatriz_Embed::build(['method' => 'iframe', 'product' => 'CUS-MP-01'], connected_data(), false)['html'];
    has('src="https://andes.rutamatriz.com/widget/CUS-MP-01?key=pk_live_andes_x1&amp;lang=es&amp;currency=USD&amp;theme=0A3A73&amp;radius=12&amp;reviews=1"', $iframe);
    has('data-rutamatriz-propagate', $iframe);
    $link = Rutamatriz_Embed::build(Rutamatriz_Attributes::from_shortcode(['metodo' => 'link', 'texto' => '<b>Ver tours</b>']), connected_data(), false)['html'];
    has('data-rutamatriz-propagate>Ver tours</a>', $link);
});

check('el botón usa el cargador clásico con sus data-*', function () {
    $embed = Rutamatriz_Embed::build(['method' => 'script'], connected_data(), false);
    has('data-kipucontrol-open>Reservar</button>', $embed['html']);
    same('rutamatriz-button', $embed['scripts'][0]['handle']);
    same(['key' => 'pk_live_andes_x1', 'lang' => 'es', 'currency' => 'USD', 'theme' => '#0A3A73', 'radius' => '12', 'product' => 'CUS-MP-01', 'reviews' => '1', 'host' => 'https://andes.rutamatriz.com'], $embed['scripts'][0]['data']);
});

check('limpia atributos peligrosos', function () {
    $options = Rutamatriz_Attributes::resolve(['product' => '"><script>x</script>', 'radius' => '99', 'theme' => 'red', 'method' => 'otro'], []);
    same('scriptxscript', $options['product']);
    same(24, $options['radius']);
    same('#0A3A73', $options['theme']);
    same('webcomponent', $options['method']);
});

check('conecta, guarda los datos y verifica el dominio en el mismo paso', function () {
    $code = code_for('https://api.rutamatriz.com/api/v1');
    $data = connected_data();
    WpStub::$responses[] = reply(200, ['data' => $data]);
    WpStub::$responses[] = reply(200, ['data' => ['domain' => 'blog.andeshorizonte.pe', 'status' => 'verificado', 'verified_at' => '2026-12-15T15:00:00Z', 'message' => null]]);
    $result = Rutamatriz_Sync::connect($code);
    same('verificado', $result['domain']['status'] ?? null);
    same('https://api.rutamatriz.com/api/v1/public/wordpress/connect', WpStub::$requests[0]['url']);
    same('Bearer '.$code, WpStub::$requests[0]['args']['headers']['Authorization']);
    same(['site_url' => 'https://blog.andeshorizonte.pe', 'plugin_version' => '1.0.0'], json_decode(WpStub::$requests[0]['args']['body'], true));
    same('https://api.rutamatriz.com/api/v1/public/wordpress/verify', WpStub::$requests[1]['url']);
    same($code, get_option(Rutamatriz_Connection::OPTION_CODE));
    same(true, Rutamatriz_Connection::connected());
    same(null, Rutamatriz_Verification::payload());
});

check('mientras el dominio está pendiente publica el token de verificación', function () {
    update_option(Rutamatriz_Connection::OPTION_CODE, code_for('https://api.rutamatriz.com/api/v1'));
    update_option(Rutamatriz_Connection::OPTION_DATA, connected_data());
    same(['token' => 'kipucontrol-verify=ab12cd34'], Rutamatriz_Verification::payload());
    $response = Rutamatriz_Verification::respond();
    same(200, $response->status);
    same('no-store', $response->headers['Cache-Control']);
});

check('una clave revocada devuelve el mensaje del servidor y no guarda nada', function () {
    WpStub::$responses[] = reply(401, ['code' => 'WP_KEY_INVALID', 'message' => 'La clave de conexión no es válida o fue revocada.']);
    $result = Rutamatriz_Sync::connect(code_for('https://api.rutamatriz.com/api/v1'));
    same(true, is_wp_error($result));
    same('WP_KEY_INVALID', $result->get_error_code());
    same('La clave de conexión no es válida o fue revocada.', $result->get_error_message());
    same(false, Rutamatriz_Connection::connected());
});

check('la sincronización diaria anota el error sin desconectar el sitio', function () {
    update_option(Rutamatriz_Connection::OPTION_CODE, code_for('https://api.rutamatriz.com/api/v1'));
    update_option(Rutamatriz_Connection::OPTION_DATA, connected_data() + ['latest_version' => '1.1.0']);
    $result = Rutamatriz_Sync::refresh();
    same(true, is_wp_error($result));
    same(true, Rutamatriz_Connection::connected());
    has('No pudimos comunicarnos', (string) Rutamatriz_Connection::data()['last_note']);
    same(true, Rutamatriz_Connection::update_available());
});

$total = $results['ok'] + count($results['fail']);

foreach ($results['fail'] as $failure) {
    fwrite(STDERR, "FALLA {$failure}\n");
}

fwrite(STDOUT, "Pruebas del plugin: {$results['ok']} de {$total} correctas.\n");
exit($results['fail'] === [] ? 0 : 1);
