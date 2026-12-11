<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\WhatsappMedia;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Support\IntegrationCatalog;
use App\Domain\Platform\Support\WhatsappWebhook;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class MetaWhatsappMedia implements WhatsappMedia
{
    public function __construct(private readonly WhatsappWebhook $platform) {}

    public function upload(?array $sender, string $contents, string $mime, string $fileName): AdapterResult
    {
        if ($sender === null || blank($sender['access_token'] ?? null) || blank($sender['phone_number_id'] ?? null)) {
            return AdapterResult::permanent(IntegrationCatalog::missing('whatsapp'));
        }

        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            return AdapterResult::permanent('WhatsApp admite archivos de hasta 16 MB.');
        }

        $response = MetaGraph::call(fn (): Response => Http::timeout(60)->acceptJson()->withToken((string) $sender['access_token'])
            ->attach('file', $contents, $fileName, ['Content-Type' => $mime])
            ->post(MetaGraph::url($this->platform->apiVersion(), "{$sender['phone_number_id']}/media"), ['messaging_product' => 'whatsapp', 'type' => $mime]));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        $id = (string) $response->json('id', '');

        if (! $response->successful() || $id === '') {
            return $response->successful() ? AdapterResult::transient('Meta no devolvió el identificador del archivo.') : MetaGraph::failure($response);
        }

        return AdapterResult::success('subido', $id);
    }

    public function download(?array $sender, string $mediaId): AdapterResult
    {
        if ($sender === null || blank($sender['access_token'] ?? null)) {
            return AdapterResult::permanent(IntegrationCatalog::missing('whatsapp'));
        }

        if (preg_match('/^[0-9A-Za-z_.-]{3,120}$/', $mediaId) !== 1) {
            return AdapterResult::permanent('El identificador del archivo de WhatsApp no es válido.');
        }

        $token = (string) $sender['access_token'];
        $info = MetaGraph::call(fn (): Response => MetaGraph::client($token)->get(MetaGraph::url($this->platform->apiVersion(), $mediaId)));

        if ($info instanceof AdapterResult) {
            return $info;
        }

        if (! $info->successful()) {
            return MetaGraph::failure($info);
        }

        $url = (string) $info->json('url', '');
        $size = (int) $info->json('file_size', 0);

        if ($url === '' || ! str_starts_with($url, 'https://')) {
            return AdapterResult::permanent('Meta no entregó el enlace del archivo.');
        }

        if ($size > self::MAX_BYTES) {
            return AdapterResult::permanent('El archivo pesa más de 16 MB y no se guardó.');
        }

        $file = MetaGraph::call(fn (): Response => Http::timeout(60)->withToken($token)->get($url));

        if ($file instanceof AdapterResult) {
            return $file;
        }

        if (! $file->successful()) {
            return MetaGraph::failure($file);
        }

        $contents = $file->body();
        $sha = (string) $info->json('sha256', '');

        if ($sha !== '' && ! hash_equals(strtolower($sha), hash('sha256', $contents))) {
            return AdapterResult::transient('El archivo llegó incompleto desde Meta. Lo volveremos a intentar.');
        }

        return AdapterResult::success('descargado', $mediaId, ['contents' => base64_encode($contents), 'mime' => (string) $info->json('mime_type', (string) $file->header('Content-Type'))]);
    }
}
