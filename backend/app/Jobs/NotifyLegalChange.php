<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Crm\Support\Advisors;
use App\Domain\Landing\Support\LandingLegalTexts;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

final class NotifyLegalChange implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const EVENT = 'plataforma.textos_legales';

    public int $timeout = 600;

    public int $tries = 3;

    public function __construct(public readonly string $versionId)
    {
        $this->onQueue('notifications');
    }

    public function handle(LandingLegalTexts $texts, TenantDatabase $tenants, TenantContext $context): void
    {
        $table = DB::connection('pgsql_platform')->table(LandingLegalTexts::TABLE);
        $version = $table->clone()->where('id', $this->versionId)->first();

        if ($version === null || $version->status === 'borrador') {
            return;
        }

        [$subject, $body] = $this->message($version);
        $source = $version->status === 'retirado' ? 'legal_withdrawn' : 'legal_version';
        $previous = $context->id();
        $notified = 0;

        try {
            foreach ($texts->recipients() as $tenantId) {
                $tenants->run((string) $tenantId, function () use ($version, $subject, $body, $source, &$notified): void {
                    $notified++;

                    if (DB::table('notif_messages')->where(['event_code' => self::EVENT, 'source_type' => $source, 'source_id' => $version->id])->exists()) {
                        return;
                    }

                    $notices = app(StaffNotices::class);
                    $admins = app(Advisors::class)->all(['tenant_admin'])->pluck('id');
                    $notices->toUsers($admins, self::EVENT, $subject, $body, $source, (string) $version->id);
                    $admins->each(fn (mixed $id): ?string => $notices->emailUser((string) $id, self::EVENT, $subject, $body, $source, (string) $version->id));
                });
            }
        } finally {
            $previous === null ? $context->clear() : $context->set($previous);
        }

        if ($version->status === 'publicado') {
            $table->clone()->where('id', $version->id)->update(['notified_at' => now(), 'notified_tenants' => $notified]);
        }
    }

    private function message(object $version): array
    {
        $title = (string) json_decode((string) $version->content, true)['title'];
        $date = CarbonImmutable::parse($version->effective_on)->format('d/m/Y');
        $link = rtrim((string) config('app.frontend_url'), '/')."/software/legal/{$version->document}";

        if ($version->status === 'retirado') {
            return [
                ProductName::text("{$title} de {producto}: la versión {$version->version} no entrará en vigencia"),
                "Retiramos la versión anunciada para el {$date}. Siguen vigentes las condiciones actuales.\n\nMotivo: {$version->withdrawn_reason}\n\nTexto vigente: {$link}",
            ];
        }

        $exit = $version->document === LandingLegalTexts::TERMS ? "\n\nSi no estás de acuerdo, puedes cancelar la suscripción antes de esa fecha desde Administración." : '';

        return [
            ProductName::text("{$title} de {producto}: cambios desde el {$date}"),
            "Qué cambia: {$version->note}\n\nLa versión {$version->version} rige desde el {$date}. Léela completa en {$link}?version={$version->version}{$exit}",
        ];
    }
}
