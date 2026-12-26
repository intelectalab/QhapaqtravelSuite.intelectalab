<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Integrations\Support\AttachmentGuard;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use stdClass;

final class PlatformBlogImages
{
    public const SITES = ['kipucontrol', 'rutaslibres'];

    public const LANDING = 'landing';

    public const MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const MAX_BYTES = 5 * 1024 * 1024;

    private const AUDIT = 'Imagen del blog';

    public function __construct(private readonly AttachmentGuard $guard, private readonly PlatformSession $session) {}

    public function store(UploadedFile $file, string $site, PlatformUser $actor, string $entity = self::AUDIT): array
    {
        $mime = (string) $file->getMimeType();

        if (! isset(self::MIME[$mime])) {
            throw ApiException::unprocessable('BLOG-IMG-01', 'Sube una imagen JPG, PNG o WebP.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ApiException::unprocessable('BLOG-IMG-01', 'La imagen pesa más de 5 MB. Redúcela y vuelve a intentarlo.');
        }

        $id = (string) Str::uuid7();
        $name = Str::limit($file->getClientOriginalName() ?: 'imagen.'.self::MIME[$mime], 190, '');
        $this->guard->ensureCleanFile((string) $file->getRealPath(), $name, $entity, $id);
        $size = @getimagesize((string) $file->getRealPath()) ?: [null, null];
        $disk = (string) config('filesystems.default');
        $path = "platform/blog/{$site}/{$id}.".self::MIME[$mime];

        if (! Storage::disk($disk)->put($path, (string) file_get_contents((string) $file->getRealPath()))) {
            throw ApiException::unprocessable('BLOG-IMG-01', 'No pudimos guardar la imagen. Inténtalo de nuevo.');
        }

        $this->db()->table('platform_blog_images')->insert([
            'id' => $id, 'site' => $site, 'file_name' => $name, 'mime' => $mime, 'size_bytes' => (int) $file->getSize(),
            'width' => $size[0], 'height' => $size[1], 'storage_disk' => $disk, 'storage_path' => $path, 'uploaded_by' => $actor->getKey(),
        ]);

        if ($site !== self::LANDING) {
            $this->session->log($entity, $id, 'subir imagen', null, $site.' · '.$name, $actor);
        }

        return $this->present((object) ['id' => $id, 'file_name' => $name, 'width' => $size[0], 'height' => $size[1], 'created_at' => now()]);
    }

    public function forget(?string $id, string $site): void
    {
        $image = $this->exists($id, $site) ? $this->file((string) $id) : null;

        if ($image === null) {
            return;
        }

        $this->db()->table('platform_blog_images')->where('id', $id)->where('site', $site)->delete();
        Storage::disk((string) $image->storage_disk)->delete((string) $image->storage_path);
    }

    public function exists(?string $id, string $site): bool
    {
        return $id !== null && Str::isUuid($id) && $this->db()->table('platform_blog_images')->where('id', $id)->where('site', $site)->exists();
    }

    public function file(string $id): ?stdClass
    {
        $image = Str::isUuid($id) ? $this->db()->table('platform_blog_images')->where('id', $id)->first(['storage_disk', 'storage_path', 'mime']) : null;

        return $image !== null && Storage::disk((string) $image->storage_disk)->exists((string) $image->storage_path) ? $image : null;
    }

    private function present(object $row): array
    {
        return ['id' => (string) $row->id, 'name' => (string) $row->file_name, 'width' => $row->width !== null ? (int) $row->width : null, 'height' => $row->height !== null ? (int) $row->height : null, 'uploaded_at' => Carbon::parse($row->created_at)->toIso8601String()];
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
