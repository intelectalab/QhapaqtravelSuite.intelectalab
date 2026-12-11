<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Integrations\Support\AttachmentGuard;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Storage\SignedUploadHeaders;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ConversationAttachments
{
    public const MAX_BYTES = 16 * 1024 * 1024;

    public const MAX_FILES = 5;

    public const MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public const INBOUND_MIME = [
        ...self::MIME,
        'image/gif' => 'gif',
        'audio/ogg' => 'ogg',
        'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/aac' => 'aac',
        'audio/amr' => 'amr',
        'video/mp4' => 'mp4',
        'video/3gpp' => '3gp',
        'text/plain' => 'txt',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];

    private const TTL_MINUTES = 30;

    public static function baseMime(string $mime): string
    {
        return mb_strtolower(trim(explode(';', $mime)[0]));
    }

    public static function whatsappType(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') && $mime !== 'image/gif' => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
    }

    public function __construct(private readonly AttachmentGuard $guard, private readonly TenantContext $context) {}

    public function upload(UploadedFile $file, User $actor): array
    {
        $mime = $this->mime((string) $file->getMimeType());
        $size = (int) $file->getSize();
        $this->size($size);
        $name = Str::limit($file->getClientOriginalName() ?: 'adjunto', 200, '');
        $this->guard->ensureCleanFile((string) $file->getRealPath(), $name, 'Conversación', 'adjunto');
        $tenantId = $this->context->idOrFail();
        $uploadId = (string) Str::uuid7();
        $path = $this->path($tenantId, $uploadId, $mime);

        if ($this->disk()->put($path, MessageCipher::sealFile((string) file_get_contents((string) $file->getRealPath()))) === false) {
            throw ApiException::conflict('INB-BR-11', 'No pudimos guardar el archivo. Inténtalo de nuevo en unos segundos.');
        }

        $this->remember($tenantId, $uploadId, $actor, $path, $name, $mime, $size, (string) hash_file('sha256', (string) $file->getRealPath()), true);

        return ['upload_id' => $uploadId, 'file_name' => $name, 'mime' => $mime, 'size' => $size];
    }

    public function storeInbound(string $base64, string $fileName, string $mime, string $conversationCode): array
    {
        $mime = self::baseMime($mime);

        if (! isset(self::INBOUND_MIME[$mime])) {
            throw ApiException::unprocessable('INB-BR-11', 'La bandeja no guarda archivos de ese tipo.');
        }

        $contents = base64_decode($base64, true);

        if ($contents === false) {
            throw ApiException::unprocessable('INB-BR-11', 'El adjunto no viene en base64.');
        }

        $size = strlen($contents);
        $this->size($size);
        $name = Str::limit(trim($fileName) ?: 'adjunto', 200, '');
        $this->guard->ensureClean($contents, $name, 'Conversación', $conversationCode);
        $path = $this->path($this->context->idOrFail(), (string) Str::uuid7(), $mime);

        if ($this->disk()->put($path, MessageCipher::sealFile($contents)) === false) {
            throw ApiException::conflict('INB-BR-11', 'No pudimos guardar el archivo.');
        }

        return ['path' => $path, 'file_name' => $name, 'mime' => $mime, 'size' => $size, 'sha256' => hash('sha256', $contents)];
    }

    public function presign(array $data, User $actor): array
    {
        $mime = $this->mime((string) $data['mime']);
        $size = (int) $data['size'];
        $this->size($size);
        $disk = $this->disk();

        if (! $disk->providesTemporaryUploadUrls()) {
            throw ApiException::conflict('INB-BR-11', 'El almacenamiento no admite cargas prefirmadas. Adjunta el archivo desde la bandeja.');
        }

        $tenantId = $this->context->idOrFail();
        $uploadId = (string) Str::uuid7();
        $path = $this->path($tenantId, $uploadId, $mime);
        $expires = now()->addMinutes(self::TTL_MINUTES);
        $signed = $disk->temporaryUploadUrl($path, $expires, ['ContentType' => $mime]);
        $this->remember($tenantId, $uploadId, $actor, $path, Str::limit((string) $data['file_name'], 200, ''), $mime, $size, Str::lower((string) $data['sha256']), false);

        return [
            'upload_id' => $uploadId,
            'method' => 'PUT',
            'url' => $signed['url'],
            'headers' => SignedUploadHeaders::from($mime, $signed),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    public function claim(array $uploadIds, User $actor, string $conversationCode): array
    {
        $tenantId = $this->context->idOrFail();

        return array_map(function (string $uploadId) use ($tenantId, $actor, $conversationCode): array {
            $pending = Cache::get($this->key($tenantId, $uploadId));

            if (! is_array($pending) || $pending['user_id'] !== $actor->getKey()) {
                throw ApiException::unprocessable('INB-BR-11', 'Un adjunto ya no está disponible. Vuelve a adjuntarlo.');
            }

            if (! $pending['scanned']) {
                $disk = $this->disk();

                if (! $disk->exists($pending['path']) || $disk->size($pending['path']) !== $pending['size']) {
                    throw ApiException::unprocessable('INB-BR-11', "El archivo {$pending['file_name']} todavía no se terminó de subir.");
                }

                $contents = (string) $disk->get($pending['path']);

                try {
                    $this->guard->ensureClean($contents, (string) $pending['file_name'], 'Conversación', $conversationCode);
                } catch (ApiException $blocked) {
                    if ($blocked->ruleCode === 'FILE_INFECTED') {
                        $disk->delete($pending['path']);
                        Cache::forget($this->key($tenantId, $uploadId));
                    }

                    throw $blocked;
                }

                $disk->put($pending['path'], MessageCipher::sealFile($contents));
                $pending['scanned'] = true;
                Cache::put($this->key($tenantId, $uploadId), $pending, now()->addMinutes(self::TTL_MINUTES));
            }

            return [...$pending, 'upload_id' => $uploadId];
        }, array_values(array_unique($uploadIds)));
    }

    public function release(array $claimed): void
    {
        $tenantId = $this->context->idOrFail();

        foreach ($claimed as $file) {
            Cache::forget($this->key($tenantId, (string) $file['upload_id']));
        }
    }

    private function remember(string $tenantId, string $uploadId, User $actor, string $path, string $name, string $mime, int $size, string $sha256, bool $scanned): void
    {
        Cache::put($this->key($tenantId, $uploadId), [
            'user_id' => $actor->getKey(),
            'path' => $path,
            'file_name' => $name,
            'mime' => $mime,
            'size' => $size,
            'sha256' => $sha256,
            'scanned' => $scanned,
        ], now()->addMinutes(self::TTL_MINUTES));
    }

    private function mime(string $mime): string
    {
        if (! isset(self::MIME[$mime])) {
            throw ApiException::unprocessable('INB-BR-11', 'Solo puedes adjuntar imágenes (JPG, PNG, WebP) o PDF.');
        }

        return $mime;
    }

    private function size(int $size): void
    {
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ApiException::unprocessable('INB-BR-11', 'Cada adjunto puede pesar hasta 16 MB.');
        }
    }

    private function path(string $tenantId, string $id, string $mime): string
    {
        return "tenants/{$tenantId}/inbox/{$id}.".(self::INBOUND_MIME[$mime] ?? 'bin');
    }

    private function key(string $tenantId, string $uploadId): string
    {
        return "inbox:attachment-upload:{$tenantId}:{$uploadId}";
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk((string) config('filesystems.default'));
    }
}
