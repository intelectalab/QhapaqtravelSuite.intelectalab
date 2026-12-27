<?php

use App\Domain\Booking\Support\PassengerCount;

it('escribe la cantidad de pasajeros en singular y plural', function () {
    expect(PassengerCount::label(1))->toBe('1 pasajero')
        ->and(PassengerCount::label(4))->toBe('4 pasajeros')
        ->and(PassengerCount::named('Full Day Paracas', 1))->toBe('Full Day Paracas (1 pasajero)');
});

it('conserva la cantidad aunque el nombre llegue al límite', function () {
    $name = PassengerCount::named(str_repeat('a', 250), 12);

    expect(mb_strlen($name))->toBe(200)->and($name)->toEndWith(' (12 pasajeros)');
});

it('actualiza la cantidad de los nombres nuevos y de los anteriores', function (string $before) {
    expect(PassengerCount::renamed($before, 5))->toBe('Tour (5 pasajeros)');
})->with(['Tour (4 pasajeros)', 'Tour (1 pasajero)', 'Tour (4 pax)']);

it('no toca un nombre sin cantidad', function () {
    expect(PassengerCount::renamed('Traslado ×2', 5))->toBe('Traslado ×2');
});
