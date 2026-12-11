<?php

use App\Domain\Booking\Actions\Support\ServicesFromQuoteItem;

it('M10: un transporte cobrado por pasajero no pide recursos; el privado y el traslado sí', function () {
    $kind = (new ReflectionClass(ServicesFromQuoteItem::class))->getMethod('kindFor');
    $builder = (new ReflectionClass(ServicesFromQuoteItem::class))->newInstanceWithoutConstructor();

    expect($kind->invoke($builder, 'Transporte', 'pax'))->toBe(['traslado', false])
        ->and($kind->invoke($builder, 'Transporte', 'vehículo'))->toBe(['traslado', true])
        ->and($kind->invoke($builder, 'Traslado', 'pax'))->toBe(['traslado', true])
        ->and($kind->invoke($builder, 'Guía', 'servicio'))->toBe(['tour', true]);
});
