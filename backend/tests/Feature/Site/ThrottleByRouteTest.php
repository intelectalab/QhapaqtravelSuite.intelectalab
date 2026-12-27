<?php

beforeEach(fn () => $this->withServerVariables(['REMOTE_ADDR' => '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254)]));

it('navegar el sitio no gasta el límite de las rutas de pago', function () {
    foreach (range(1, 12) as $visit) {
        $this->getJson('/api/v1/public/site/tags', siteOf())->assertOk();
    }

    expect($this->postJson('/api/v1/public/checkout/orders', [], siteOf(extra: critical()))->status())->not->toBe(429);
});

it('cada ruta conserva su propio límite por minuto', function () {
    $statuses = array_map(fn (): int => $this->postJson('/api/v1/public/checkout/orders', [], siteOf(extra: critical()))->status(), range(1, 11));

    expect(array_slice($statuses, 0, 10))->not->toContain(429)
        ->and($statuses[10])->toBe(429);
});
