<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\WhatsappMedia;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Support\IntegrationReadiness;

final class FakeWhatsappMedia implements WhatsappMedia
{
    public array $uploaded = [];

    public array $files = [];

    public function upload(?array $sender, string $contents, string $mime, string $fileName): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('whatsapp')) !== null) {
            return $unavailable;
        }

        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            return AdapterResult::permanent('WhatsApp admite archivos de hasta 16 MB.');
        }

        $id = 'FAKE-MEDIA-'.substr(hash('sha256', $contents.$fileName), 0, 16);
        $this->uploaded[] = ['id' => $id, 'mime' => $mime, 'file_name' => $fileName, 'size' => strlen($contents)];

        return AdapterResult::success('subido', $id, ['simulated' => true]);
    }

    public function download(?array $sender, string $mediaId): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::unavailable('whatsapp')) !== null) {
            return $unavailable;
        }

        $file = $this->files[$mediaId] ?? null;

        if ($file === null) {
            return AdapterResult::permanent('Meta ya no tiene ese archivo: los medios se guardan 30 días.');
        }

        if ($file === 'transitorio') {
            return AdapterResult::transient('Meta respondió con un error temporal.');
        }

        return AdapterResult::success('descargado', $mediaId, ['contents' => base64_encode((string) $file['contents']), 'mime' => (string) $file['mime'], 'simulated' => true]);
    }
}
