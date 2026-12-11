<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Filesystem\Filesystem;

final class TestStorage
{
    public const ROOT = '/tmp/kipu-pruebas-storage';

    private const FOLDERS = ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/testing', 'framework/views', 'logs'];

    private static ?string $path = null;

    public static function prepare(): string
    {
        if (self::$path !== null) {
            return self::$path;
        }

        $token = getenv('TEST_TOKEN') ?: ($_SERVER['TEST_TOKEN'] ?? '');
        $root = rtrim((string) (getenv('KIPU_TEST_STORAGE') ?: self::ROOT), '/');
        $path = $root.($token !== '' ? '-'.$token : '').'-'.getmypid();

        foreach (self::FOLDERS as $folder) {
            if (! is_dir($path.'/'.$folder)) {
                mkdir($path.'/'.$folder, 0775, true);
            }
        }

        $_ENV['LARAVEL_STORAGE_PATH'] = $path;
        $_SERVER['LARAVEL_STORAGE_PATH'] = $path;
        putenv('LARAVEL_STORAGE_PATH='.$path);

        register_shutdown_function(static function () use ($path): void {
            (new Filesystem)->deleteDirectory($path);
        });

        return self::$path = $path;
    }
}
