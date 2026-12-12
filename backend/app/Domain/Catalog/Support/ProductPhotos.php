<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use App\Domain\Integrations\Support\AttachmentGuard;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use stdClass;

final class ProductPhotos
{
    public const MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const PREFIX = 'upload:';

    public function __construct(private readonly TenantContext $context, private readonly AttachmentGuard $guard) {}

    public static function isUpload(?string $path): bool
    {
        return $path !== null && str_starts_with($path, self::PREFIX);
    }

    public static function saved(): Builder
    {
        return DB::table('catalog_product_media')->where('kind', 'image')->whereNull('wizard_pending_at');
    }

    public function store(UploadedFile $file, string $productCode): array
    {
        $mime = (string) $file->getMimeType();

        if (! isset(self::MIME[$mime])) {
            throw ApiException::unprocessable('CAT-BR-29', 'Sube una foto JPG, PNG o WebP.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ApiException::unprocessable('CAT-BR-29', 'La foto pesa más de 5 MB. Redúcela y vuelve a intentarlo.');
        }

        $key = (string) Str::uuid7();
        $name = Str::limit($file->getClientOriginalName() ?: 'foto.'.self::MIME[$mime], 190, '');
        $this->guard->ensureCleanFile((string) $file->getRealPath(), $name, 'Producto', $productCode);
        $size = @getimagesize((string) $file->getRealPath()) ?: [null, null];
        $disk = (string) config('filesystems.default');
        $path = "tenants/{$this->context->id()}/catalog/{$key}.".self::MIME[$mime];

        if (! Storage::disk($disk)->put($path, (string) file_get_contents((string) $file->getRealPath()))) {
            throw ApiException::unprocessable('CAT-BR-29', 'No pudimos guardar la foto. Inténtalo de nuevo.');
        }

        return ['storage_path' => self::PREFIX.$key, 'file_disk' => $disk, 'file_path' => $path, 'file_name' => $name, 'mime' => $mime, 'size_bytes' => (int) $file->getSize(), 'width' => $size[0], 'height' => $size[1]];
    }

    public function discard(array $stored): void
    {
        Storage::disk($stored['file_disk'])->delete($stored['file_path']);
    }

    public function forget(object $row): void
    {
        if (! self::isUpload($row->storage_path ?? null) || empty($row->file_path)) {
            return;
        }

        $shared = DB::table('catalog_product_media')->where('storage_path', $row->storage_path)->where('id', '<>', $row->id)->exists();

        if (! $shared) {
            DB::afterCommit(fn () => Storage::disk((string) $row->file_disk)->delete((string) $row->file_path));
        }
    }

    public function find(string $key, ?string $productId = null, bool $visibleOnly = false): ?stdClass
    {
        if (! Str::isUuid($key)) {
            return null;
        }

        $row = DB::table('catalog_product_media as m')
            ->join('catalog_products as p', 'p.id', '=', 'm.product_id')
            ->where('m.storage_path', self::PREFIX.$key)
            ->whereNotNull('m.file_path')
            ->when($productId !== null, fn ($query) => $query->where('m.product_id', $productId))
            ->when($visibleOnly, fn ($query) => $query->where('m.is_visible', true)->whereNull('p.deleted_at'))
            ->first(['m.file_disk', 'm.file_path', 'm.mime']);

        return $row !== null && Storage::disk((string) $row->file_disk)->exists((string) $row->file_path) ? $row : null;
    }
}
