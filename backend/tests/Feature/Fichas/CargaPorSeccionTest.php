<?php

it('tesorería sin include trae los movimientos y con include vacío los omite sin cambiar el resto', function () {
    actingAsSeed('U07');

    $full = $this->getJson('/api/v1/treasury/accounts')->assertOk()->json('data');
    $light = $this->getJson('/api/v1/treasury/accounts?include=')->assertOk()->json('data');
    $listed = $this->getJson('/api/v1/treasury/accounts?include=movements')->assertOk()->json('data');

    expect($full)->toHaveKey('movements')
        ->and($light)->not->toHaveKey('movements')
        ->and($listed['movements'])->toEqual($full['movements'])
        ->and(collect($full)->except('movements')->all())->toEqual($light);
});

it('la configuración de reservas del producto omite las reglas si no se piden y las trae con include=rules', function () {
    actingAsSeed('U01');

    $full = $this->getJson('/api/v1/catalog/products/CUS-GAS-EXP/booking-config')->assertOk()->json('data');
    $light = $this->getJson('/api/v1/catalog/products/CUS-GAS-EXP/booking-config?include=')->assertOk()->json('data');
    $listed = $this->getJson('/api/v1/catalog/products/CUS-GAS-EXP/booking-config?include=rules')->assertOk()->json('data');

    expect($full['rules'])->not->toBeEmpty()
        ->and($light)->not->toHaveKey('rules')
        ->and($listed['rules'])->toEqual($full['rules'])
        ->and(collect($full)->except('rules')->all())->toEqual($light);
});

it('el parámetro include no salta los permisos de las fichas', function () {
    actingAsSeed('U03');

    expect($this->getJson('/api/v1/treasury/accounts?include='))->toBeApiError(403);
});
