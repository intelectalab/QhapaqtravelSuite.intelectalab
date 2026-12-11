<?php

use Illuminate\Support\Facades\Storage;

it('las pruebas escriben en una carpeta temporal propia y no en el almacenamiento de la aplicación', function () {
    expect(storage_path())->toStartWith('/tmp/kipu-pruebas-storage')
        ->and(Storage::disk('local')->path('x'))->toStartWith('/tmp/kipu-pruebas-storage')
        ->and(Storage::disk('public')->path('x'))->toStartWith('/tmp/kipu-pruebas-storage')
        ->and(config('view.compiled'))->toStartWith('/tmp/kipu-pruebas-storage');

    Storage::disk('local')->put('tanda-d/prueba.txt', 'hola');

    expect(file_exists(base_path('storage/app/private/tanda-d/prueba.txt')))->toBeFalse();
});
