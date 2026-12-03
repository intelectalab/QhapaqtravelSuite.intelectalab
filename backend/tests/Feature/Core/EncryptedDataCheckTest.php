<?php

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

function cifradoOtraClave(): array
{
    $key = Encrypter::generateKey((string) config('app.cipher'));

    return ['base64:'.base64_encode($key), new Encrypter($key, (string) config('app.cipher'))];
}

function cifradoGuardar(string $payload): void
{
    DB::connection('pgsql_platform')->table('platform_settings')->updateOrInsert(['key' => 'prueba_cifrado'], ['value' => json_encode(['secreto' => $payload]), 'updated_at' => now()]);
}

function cifradoUsarClavesAnteriores(array $keys): void
{
    config(['app.previous_keys' => $keys]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
}

function cifradoRevisar(array $extra = []): array
{
    return ['--connection' => 'pgsql_platform', '--tabla' => ['platform_settings'], ...$extra];
}

it('cifrado:revisar confirma cuando todo se lee con la clave actual', function () {
    cifradoGuardar(Crypt::encryptString('clave-smtp'));

    $this->artisan('cifrado:revisar', cifradoRevisar())->expectsOutputToContain('se leen con la clave actual')->assertSuccessful();
});

it('cifrado:revisar falla si un valor se cifró con una clave que ya no se tiene', function () {
    [, $foreign] = cifradoOtraClave();
    cifradoGuardar($foreign->encryptString('clave-smtp'));

    $this->artisan('cifrado:revisar', cifradoRevisar())->expectsOutputToContain('no se pueden leer con ninguna clave')->assertFailed();
});

it('cifrado:revisar --recifrar pasa a la clave actual lo que solo se leía con la anterior', function () {
    [$oldKey, $old] = cifradoOtraClave();
    $payload = $old->encryptString('clave-smtp');
    cifradoGuardar($payload);
    cifradoUsarClavesAnteriores([$oldKey]);

    $this->artisan('cifrado:revisar', cifradoRevisar())->expectsOutputToContain('--recifrar')->assertSuccessful();
    $this->artisan('cifrado:revisar', cifradoRevisar(['--recifrar' => true]))->expectsOutputToContain('quedaron con la clave actual')->assertSuccessful();

    $stored = json_decode((string) DB::connection('pgsql_platform')->table('platform_settings')->where('key', 'prueba_cifrado')->value('value'), true)['secreto'];
    cifradoUsarClavesAnteriores([]);

    expect($stored)->not->toBe($payload)
        ->and(Crypt::decryptString($stored))->toBe('clave-smtp');
});
