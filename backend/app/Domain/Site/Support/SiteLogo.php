<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Throwable;

final class SiteLogo
{
    public const SECTION = 'site_logo';

    public const DEFAULT_USE = true;

    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function useInDocuments(): bool
    {
        return (bool) ($this->settings->section(self::SECTION)['use_in_documents'] ?? self::DEFAULT_USE);
    }

    public function setUseInDocuments(bool $value, User $user): bool
    {
        $before = $this->useInDocuments();

        if ($before !== $value) {
            $this->settings->save(self::SECTION, ['use_in_documents' => $value], $user);
            $this->audit->log(SiteDesignStudio::AUDIT, 'Logo en documentos y portales', 'actualizar', $before ? 'Sí' : 'No', $value ? 'Sí' : 'No');
        }

        return $value;
    }

    public function urls(): ?array
    {
        if (! $this->context->has() || ! $this->useInDocuments()) {
            return null;
        }

        $brand = $this->publishedBrand();
        $light = $this->live($brand['logo_light'] ?? null);

        if ($light === null) {
            return null;
        }

        $dark = $this->live($brand['logo_dark'] ?? null) ?? $light;
        $base = '/sitio/'.$this->context->tenant()->subdomain.'/imagen/';

        return ['light' => $base.$light->id, 'dark' => $base.$dark->id];
    }

    public function dataUri(): ?string
    {
        if (! $this->context->has() || ! $this->useInDocuments()) {
            return null;
        }

        $image = $this->live($this->publishedBrand()['logo_light'] ?? null);

        if ($image === null) {
            return null;
        }

        try {
            $bytes = (string) Storage::disk((string) $image->storage_disk)->get((string) $image->storage_path);
        } catch (Throwable) {
            return null;
        }

        if ($image->mime === 'image/webp') {
            return $this->webpAsPng($bytes);
        }

        return 'data:'.$image->mime.';base64,'.base64_encode($bytes);
    }

    private function webpAsPng(string $bytes): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng')) {
            return null;
        }

        $picture = @imagecreatefromstring($bytes);

        if ($picture === false) {
            return null;
        }

        imagesavealpha($picture, true);
        ob_start();
        imagepng($picture);
        $png = (string) ob_get_clean();
        imagedestroy($picture);

        return $png === '' ? null : 'data:image/png;base64,'.base64_encode($png);
    }

    private function publishedBrand(): array
    {
        $published = DB::table('site_designs')->value('published');
        $design = is_string($published) ? (array) json_decode($published, true) : (array) $published;

        return (array) ($design['brand'] ?? []);
    }

    private function live(mixed $id): ?stdClass
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        $image = DB::table('site_design_images')->where('id', $id)->first();

        return $image !== null && Storage::disk((string) $image->storage_disk)->exists((string) $image->storage_path) ? $image : null;
    }
}
