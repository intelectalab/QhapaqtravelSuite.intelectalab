<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->registerRoot = sys_get_temp_dir().'/kipu-registrar-'.Str::lower(Str::random(8));
    File::ensureDirectoryExists($this->registerRoot);
});

afterEach(function () {
    File::deleteDirectory($this->registerRoot);
});

it('register-file crea la fila previa_actualizacion con tamaño y checksum', function () {
    $file = $this->registerRoot.'/kipucontrol-previa-20261208-0300.dump';
    File::put($file, str_repeat('copia previa ', 200));

    $this->artisan('backups:register-file', ['path' => $file, '--kind' => 'previa_actualizacion', '--reason' => 'Antes de actualizar a abc1234'])->assertSuccessful();

    $row = DB::connection('pgsql_platform')->table('platform_backups')->where('local_path', $file)->first();
    $details = json_decode((string) $row->details, true);

    expect($row->kind)->toBe('previa_actualizacion')
        ->and($row->status)->toBe('ok')
        ->and((int) $row->size_bytes)->toBe(filesize($file))
        ->and($row->checksum)->toBe(hash_file('sha256', $file))
        ->and($row->remote_status)->toBe('sin_destino')
        ->and($row->finished_at)->not->toBeNull()
        ->and($details['reason'])->toBe('Antes de actualizar a abc1234')
        ->and($details['encrypted'])->toBeFalse();
});

it('register-file marca cifrada una copia .age y aparece en la lista de copias de la consola', function () {
    $file = $this->registerRoot.'/kipucontrol-diaria-20261208-080000.tar.age';
    File::put($file, 'age-encryption.org/v1 contenido');

    $this->artisan('backups:register-file', ['path' => $file, '--kind' => 'diaria'])->assertSuccessful();
    actingAsPlatform();

    $item = collect($this->getJson('/api/v1/platform/backups')->assertOk()->json('data.items'))->firstWhere('checksum', hash_file('sha256', $file));

    expect($item['encrypted'])->toBeTrue()->and($item['location'])->toBe('servidor');
});

it('register-file rechaza un archivo que no existe o un tipo desconocido', function () {
    $this->artisan('backups:register-file', ['path' => $this->registerRoot.'/no-existe.dump'])->assertFailed();

    $file = $this->registerRoot.'/copia.dump';
    File::put($file, 'x');
    $this->artisan('backups:register-file', ['path' => $file, '--kind' => 'extraccion'])->assertFailed();

    expect(DB::connection('pgsql_platform')->table('platform_backups')->where('local_path', 'like', $this->registerRoot.'%')->count())->toBe(0);
});
