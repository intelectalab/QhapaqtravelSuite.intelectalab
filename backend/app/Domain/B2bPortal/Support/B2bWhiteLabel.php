<?php

declare(strict_types=1);

namespace App\Domain\B2bPortal\Support;

use App\Domain\Documents\Actions\ClientDocuments;
use App\Domain\Documents\Support\DocumentDraft;
use App\Domain\Documents\Support\PdfRenderer;
use App\Domain\Integrations\Support\AttachmentGuard;
use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class B2bWhiteLabel
{
    public const MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    public const MAX_LOGO_KB = 1024;

    public function __construct(
        private readonly ClientDocuments $documents,
        private readonly PdfRenderer $pdf,
        private readonly AuditLogger $audit,
        private readonly AttachmentGuard $guard,
        private readonly TenantContext $context,
    ) {}

    public function enabled(): bool
    {
        return app(OperationsSettings::class)->enabled('b2b_white_label');
    }

    public function profile(B2bAccount $account): array
    {
        $agency = $this->agency($account);

        return [
            'enabled' => $this->enabled(),
            'name' => $agency->brand_name,
            'color' => $agency->brand_color,
            'phone' => $agency->brand_phone,
            'email' => $agency->brand_email,
            'emergency_phone' => $agency->brand_emergency_phone,
            'logo' => $this->logoUri($agency),
            'fallback_name' => $agency->legal_name,
            'updated_at' => $agency->brand_updated_at,
        ];
    }

    public function save(B2bAccount $account, array $data, ?UploadedFile $logo): array
    {
        $agency = $this->agency($account);
        $stored = null;

        if ($logo !== null) {
            $stored = $this->storeLogo($agency, $logo);
        }

        $values = [
            'brand_name' => $data['name'] ?? null, 'brand_color' => isset($data['color']) ? Str::lower((string) $data['color']) : null,
            'brand_phone' => $data['phone'] ?? null, 'brand_email' => $data['email'] ?? null, 'brand_emergency_phone' => $data['emergency_phone'] ?? null,
            'brand_updated_at' => now(), 'brand_updated_by' => $account->user->getKey(),
        ];

        if ($stored !== null) {
            $values['brand_logo_path'] = $stored;
            $values['brand_logo_mime'] = (string) $logo->getMimeType();
        } elseif ((bool) ($data['remove_logo'] ?? false)) {
            $values['brand_logo_path'] = null;
            $values['brand_logo_mime'] = null;
        }

        DB::table('channel_b2b_agencies')->where('id', $agency->id)->update([...$values, 'updated_at' => now()]);

        if (($stored !== null || array_key_exists('brand_logo_path', $values)) && filled($agency->brand_logo_path)) {
            $this->disk()->delete((string) $agency->brand_logo_path);
        }

        $this->audit->log('Agencia aliada', (string) $agency->code, 'marca_blanca', (string) ($agency->brand_name ?? ''), implode(' · ', array_filter([$values['brand_name'], $values['brand_color'], $stored !== null ? 'logo nuevo' : (array_key_exists('brand_logo_path', $values) ? 'sin logo' : null)])), actor: $account->user);

        return $this->profile($account);
    }

    public function voucher(B2bAccount $account, string $code): Response
    {
        $voucher = DB::table('ops_vouchers')->where('code', $code)->where('status', '<>', 'anulado')->whereIn('reservation_id', $account->reservations()->select('id'))->first(['id', 'code'])
            ?? throw ApiException::notFound('No encontramos ese voucher en tu agencia.');

        return $this->render($account, $this->documents->draft(ClientDocuments::VOUCHER, (string) $voucher->id), "voucher-{$voucher->code}");
    }

    public function itinerary(B2bAccount $account, string $code): Response
    {
        $reservation = $account->reservation($code);

        return $this->render($account, $this->documents->draft(ClientDocuments::ITINERARY, (string) $reservation->id), "itinerario-{$reservation->code}");
    }

    private function render(B2bAccount $account, DocumentDraft $draft, string $name): Response
    {
        if (! $this->enabled()) {
            throw ApiException::forbidden('B2B-BR-40', 'La agencia no ofrece documentos en marca blanca.');
        }

        $agency = $this->agency($account);
        $brand = $this->letterhead($agency, (array) $draft->data['agency']);
        $white = new DocumentDraft($draft->docType, $draft->entityType, $draft->entityId, $draft->view, $draft->title, $draft->fileName,
            [...$draft->data, 'agency' => $brand, 'advisor' => null, 'white_label' => true, 'emergency' => filled($agency->brand_emergency_phone) ? $agency->brand_emergency_phone : ($draft->data['emergency'] ?? null)]);
        $bytes = $this->pdf->render($white);
        $file = Str::slug($name).'.pdf';
        $this->audit->log('Agencia aliada', (string) $agency->code, 'descargar_marca_blanca', null, "{$name}.pdf", actor: $account->user);

        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function letterhead(object $agency, array $base): array
    {
        $name = filled($agency->brand_name) ? (string) $agency->brand_name : (string) $agency->legal_name;
        $words = preg_split('/\s+/', trim((string) preg_replace('/\b(S\.?A\.?C?\.?|E\.?I\.?R\.?L\.?|S\.?R\.?L\.?)/u', '', $name))) ?: [];
        $color = filled($agency->brand_color) ? (string) $agency->brand_color : (string) $base['brand'];

        return [
            ...$base,
            'name' => $name,
            'legal_name' => '',
            'ruc' => '',
            'fiscal_address' => '',
            'address' => null,
            'email' => (string) ($agency->brand_email ?? $agency->booking_email ?? ''),
            'phone' => $agency->brand_phone ?? null,
            'web' => null,
            'registry' => null,
            'initials' => mb_strtoupper(mb_substr($words[0] ?? 'A', 0, 1).mb_substr($words[1] ?? '', 0, 1)),
            'brand' => $color,
            'accent' => $color,
            'logo' => $this->logoUri($agency),
        ];
    }

    private function storeLogo(object $agency, UploadedFile $logo): string
    {
        $mime = (string) $logo->getMimeType();
        $size = @getimagesize((string) $logo->getRealPath());

        if (! isset(self::MIME[$mime]) || $size === false) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'El logo debe ser una imagen PNG o JPG.', ['logo' => ['Sube un PNG o JPG.']]);
        }

        $this->guard->ensureCleanFile((string) $logo->getRealPath(), Str::limit($logo->getClientOriginalName() ?: 'logo', 120, ''), 'Agencia aliada', (string) $agency->code);
        $path = "tenants/{$this->context->idOrFail()}/b2b/brands/{$agency->code}-".Str::lower((string) Str::ulid()).'.'.self::MIME[$mime];

        if ($this->disk()->putFileAs(dirname($path), $logo, basename($path)) === false) {
            throw ApiException::conflict('B2B-BR-40', 'No pudimos guardar el logo. Inténtalo de nuevo en unos segundos.');
        }

        return $path;
    }

    private function logoUri(object $agency): ?string
    {
        if (blank($agency->brand_logo_path)) {
            return null;
        }

        try {
            $bytes = (string) $this->disk()->get((string) $agency->brand_logo_path);
        } catch (Throwable) {
            return null;
        }

        return $bytes === '' ? null : 'data:'.($agency->brand_logo_mime ?? 'image/png').';base64,'.base64_encode($bytes);
    }

    private function agency(B2bAccount $account): object
    {
        return DB::table('channel_b2b_agencies')->where('id', $account->agency->id)->first() ?? throw ApiException::notFound('La agencia no existe.');
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('filesystems.default'));
    }
}
