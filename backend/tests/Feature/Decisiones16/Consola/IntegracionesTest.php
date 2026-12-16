<?php

it('duda 13: los errores de integración enlazan a su conexión de la consola', function () {
    actingAsPlatform();
    $errors = collect($this->getJson('/api/v1/platform/operations')->assertOk()->json('data.errors'));
    $connection = fn (string $target): ?string => ($error = $errors->firstWhere('target', $target)) === null ? 'falta' : $error['connection'];

    expect($errors)->not->toBeEmpty()
        ->and($connection('WhatsApp Business API (sandbox)'))->toBe('whatsapp')
        ->and($connection('Recordatorios de pago'))->toBeNull()
        ->and($connection('Adapter tren (Ferrovía Sur Andina)'))->toBeNull()
        ->and($connection('Correo transaccional'))->toBe('correo-de-salida');
});
