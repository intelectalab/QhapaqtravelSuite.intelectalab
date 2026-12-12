<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

final class TenantBackupPackage
{
    public const LOCAL_PREFIXES = ['tenants', 'waivers'];

    private const FILES_PER_FLUSH = 400;

    public function __construct(private readonly TenantDataExport $export) {}

    public function build(string $tenantId, string $targetZip, ?string $connection = null, ?string $storageRoot = null): array
    {
        $work = storage_path('app/respaldo-'.Str::uuid7());
        File::ensureDirectoryExists($work.'/archivos');
        File::ensureDirectoryExists(dirname($targetZip));
        @unlink($targetZip);

        try {
            $data = $this->export->writeTo($work.'/datos.xlsx', $connection, $tenantId);
            $zip = $this->open($targetZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFile($work.'/datos.xlsx', 'datos.xlsx');
            $files = 0;
            $bytes = 0;

            foreach ($this->sources($tenantId, $storageRoot) as [$name, $copy]) {
                $local = $work.'/archivos/'.$files;
                $bytes += $copy($local);
                $zip->addFile($local, 'archivos/'.$name);
                $files++;

                if ($files % self::FILES_PER_FLUSH === 0) {
                    $zip->close();
                    File::cleanDirectory($work.'/archivos');
                    $zip = $this->open($targetZip, ZipArchive::CREATE);
                }
            }

            $zip->addFromString('LEEME.txt', $this->readme($tenantId, $data, $files, $bytes));

            if (! $zip->close()) {
                throw new RuntimeException('No se pudo cerrar el archivo del respaldo.');
            }
        } finally {
            File::deleteDirectory($work);
        }

        return ['size' => (int) filesize($targetZip), 'checksum' => (string) hash_file('sha256', $targetZip), 'counts' => $data['counts'], 'rows' => $data['rows'], 'files' => $files];
    }

    private function sources(string $tenantId, ?string $storageRoot): iterable
    {
        if ($storageRoot !== null) {
            $base = rtrim($storageRoot, '/').'/tenants/'.$tenantId;

            if (! is_dir($base)) {
                return;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof SplFileInfo && $file->isFile()) {
                    $path = $file->getPathname();
                    yield ['tenants/'.$tenantId.'/'.ltrim(substr($path, strlen($base)), '/'), fn (string $target): int => $this->copyLocal($path, $target)];
                }
            }

            return;
        }

        $default = (string) config('filesystems.default');
        $seen = [];

        foreach ([[$default, ['tenants']], ['local', self::LOCAL_PREFIXES]] as [$disk, $prefixes]) {
            foreach ($prefixes as $prefix) {
                foreach (Storage::disk($disk)->allFiles("{$prefix}/{$tenantId}") as $path) {
                    if (isset($seen[$path])) {
                        continue;
                    }

                    $seen[$path] = true;
                    yield [$path, fn (string $target): int => $this->copyDisk($disk, $path, $target)];
                }
            }
        }
    }

    private function copyDisk(string $disk, string $path, string $target): int
    {
        $in = Storage::disk($disk)->readStream($path);
        $out = fopen($target, 'wb');

        if (! is_resource($in) || $out === false) {
            throw new RuntimeException("No se pudo leer {$path}.");
        }

        $bytes = (int) stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $bytes;
    }

    private function copyLocal(string $path, string $target): int
    {
        if (! copy($path, $target)) {
            throw new RuntimeException("No se pudo leer {$path}.");
        }

        return (int) filesize($target);
    }

    private function open(string $path, int $flags): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path, $flags) !== true) {
            throw new RuntimeException('No se pudo crear el archivo del respaldo.');
        }

        return $zip;
    }

    private function readme(string $tenantId, array $data, int $files, int $bytes): string
    {
        $tenant = Tenant::on('pgsql_platform')->find($tenantId);
        $name = (string) ($tenant->commercial_name ?? 'la agencia');
        $when = now((string) ($tenant->timezone ?? 'America/Lima'))->format('d/m/Y H:i');
        $rows = number_format((int) $data['rows'], 0, ',', ' ');
        $sheets = count($data['counts']);
        $size = number_format($bytes / 1048576, 1, ',', ' ');

        return ProductName::text(<<<TXT
            Respaldo de {$name} en {producto}
            Generado el {$when}

            Qué contiene
            - datos.xlsx: {$rows} registros en {$sheets} hojas, una por tabla. La hoja «Resumen» dice cuántos registros tiene cada una.
              Incluye también los registros que están en la papelera (columna deleted_at con fecha).
            - archivos/: {$files} archivos ({$size} MB) con su ruta original: fotos de productos, comprobantes, vouchers, evidencias y adjuntos.

            Cómo abrirlo
            - datos.xlsx se abre con Excel, LibreOffice Calc o Google Sheets.
            - Los archivos se abren con el programa de cada tipo (visor de imágenes o de PDF).

            Qué no contiene
            - Contraseñas, claves de integraciones ni tokens de acceso.

            Este archivo es una copia de tus datos para guardarla fuera de {producto}. Guárdalo en un lugar seguro: contiene datos personales de tus clientes y pasajeros.
            TXT);
    }
}
