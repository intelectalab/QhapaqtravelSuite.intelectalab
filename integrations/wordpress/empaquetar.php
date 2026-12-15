<?php

declare(strict_types=1);

const SLUG = 'kipucontrol';
const DEFAULT_EPOCH = 1767225600;

function fail(string $message): never
{
    fwrite(STDERR, "Error: {$message}\n");
    exit(1);
}

function sources(string $dir): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));

        if ($file->isFile() && ! preg_match('#(^|/)\.#', $relative)) {
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }
    }

    ksort($files, SORT_STRING);

    return $files;
}

function header_value(string $main, string $name): string
{
    return preg_match('/^\s*\*\s*'.preg_quote($name, '/').':\s*(.+)$/mi', $main, $match) === 1 ? trim($match[1]) : '';
}

function versions(array $files): array
{
    $main = $files[SLUG.'.php'] ?? fail('Falta '.SLUG.'.php');
    $block = json_decode($files['blocks/widget/block.json'] ?? '', true);

    return [
        'cabecera del plugin' => header_value($main, 'Version'),
        'KIPUCONTROL_VERSION' => preg_match("/define\(\s*'KIPUCONTROL_VERSION',\s*'([^']+)'/", $main, $match) === 1 ? $match[1] : '',
        'readme.txt (Stable tag)' => preg_match('/^Stable tag:\s*(\S+)/mi', $files['readme.txt'] ?? '', $match) === 1 ? $match[1] : '',
        'block.json' => is_array($block) ? (string) ($block['version'] ?? '') : '',
        'index.asset.php' => preg_match("/'version'\s*=>\s*'([^']+)'/", $files['blocks/widget/index.asset.php'] ?? '', $match) === 1 ? $match[1] : '',
    ];
}

function lint(string $dir, array $files): void
{
    foreach (array_keys($files) as $relative) {
        if (! str_ends_with($relative, '.php')) {
            continue;
        }

        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($dir.'/'.$relative).' 2>&1', $output, $code);

        if ($code !== 0) {
            fail("Sintaxis en {$relative}: ".implode(' ', $output));
        }
    }

    foreach (array_keys($files) as $relative) {
        if (str_ends_with($relative, '.json') && json_decode($files[$relative]) === null) {
            fail("JSON inválido en {$relative}");
        }
    }
}

function build(array $files, string $target, int $epoch): void
{
    @unlink($target);
    $zip = new ZipArchive;

    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fail("No se pudo crear {$target}");
    }

    foreach ($files as $relative => $content) {
        $name = SLUG.'/'.$relative;
        $zip->addFromString($name, $content);
        $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 9);
        $zip->setMtimeName($name, $epoch);
        $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
    }

    $zip->close();
}

function manifest(array $files, string $archive, string $version, string $main): array
{
    return [
        'slug' => SLUG,
        'version' => $version,
        'requires_wp' => header_value($main, 'Requires at least'),
        'requires_php' => header_value($main, 'Requires PHP'),
        'size' => filesize($archive),
        'sha256' => hash_file('sha256', $archive),
        'files' => array_map(fn (string $path, string $content): array => ['path' => $path, 'sha256' => hash('sha256', $content), 'size' => strlen($content)], array_keys($files), array_values($files)),
    ];
}

function archived(string $archive): array
{
    $zip = new ZipArchive;

    if ($zip->open($archive) !== true) {
        fail("No se pudo abrir {$archive}");
    }

    $files = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $name = (string) $zip->getNameIndex($index);
        $files[substr($name, strlen(SLUG) + 1)] = hash('sha256', (string) $zip->getFromIndex($index));
    }

    $zip->close();
    ksort($files, SORT_STRING);

    return $files;
}

$options = getopt('', ['check', 'out:']);
$source = __DIR__.'/'.SLUG;
$out = rtrim((string) ($options['out'] ?? __DIR__.'/../../backend/resources/integraciones/wordpress'), '/');
$epoch = (int) (getenv('SOURCE_DATE_EPOCH') ?: DEFAULT_EPOCH);

$files = sources($source);
$versions = versions($files);

if (count(array_unique($versions)) !== 1 || reset($versions) === '') {
    fail('Las versiones no coinciden: '.json_encode($versions, JSON_UNESCAPED_UNICODE));
}

$version = (string) reset($versions);
lint($source, $files);
$expected = array_map(fn (string $content): string => hash('sha256', $content), $files);

if (isset($options['check'])) {
    $stored = json_decode((string) @file_get_contents($out.'/manifest.json'), true);
    $archive = $out.'/'.SLUG.'.zip';

    if (! is_array($stored) || ! is_file($archive)) {
        fail('No hay paquete. Corre: php integrations/wordpress/empaquetar.php');
    }

    $listed = array_column($stored['files'] ?? [], 'sha256', 'path');
    ksort($listed, SORT_STRING);

    if ($stored['version'] !== $version || $listed !== $expected || archived($archive) !== $expected || hash_file('sha256', $archive) !== $stored['sha256']) {
        fail('El paquete del plugin no está al día con su código. Corre: php integrations/wordpress/empaquetar.php');
    }

    fwrite(STDOUT, "Paquete al día: ".SLUG." {$version}, ".count($files)." archivos.\n");
    exit(0);
}

if (! is_dir($out) && ! mkdir($out, 0775, true)) {
    fail("No se pudo crear {$out}");
}

$archive = $out.'/'.SLUG.'.zip';
build($files, $archive, $epoch);
file_put_contents($out.'/manifest.json', json_encode(manifest($files, $archive, $version, $files[SLUG.'.php']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
fwrite(STDOUT, "Listo: {$archive} ({$version}, ".count($files).' archivos, sha256 '.hash_file('sha256', $archive).")\n");
