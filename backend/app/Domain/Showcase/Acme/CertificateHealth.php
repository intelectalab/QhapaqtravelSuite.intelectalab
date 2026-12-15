<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Acme;

use App\Domain\Showcase\Support\SiteHosts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CertificateHealth
{
    public const HREF = '/plataforma/integraciones/certificados';

    public function __construct(private readonly AcmeSettings $settings) {}

    public function domains(): Collection
    {
        $limit = now()->addDays($this->settings->alertDays());

        return DB::connection('pgsql_platform')->table('cms_site_domains as d')->join('tenants as t', 't.id', '=', 'd.tenant_id')
            ->where('d.status', 'verificado')
            ->where(fn ($query) => $query->where('d.ssl_status', 'error')->orWhere(fn ($inner) => $inner->whereIn('d.ssl_status', ['emitido', 'renovando'])->where('d.ssl_expires_at', '<=', $limit)))
            ->orderByRaw("case d.ssl_status when 'error' then 0 else 1 end")->orderBy('d.ssl_expires_at')->limit(50)
            ->get(['d.id', 'd.host', 'd.ssl_status', 'd.ssl_expires_at', 'd.last_error', 'd.last_check_at', 't.commercial_name as tenant'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'host' => (string) $row->host,
                'tenant' => (string) $row->tenant,
                'ssl_status' => (string) $row->ssl_status,
                'ssl_expires_at' => $row->ssl_expires_at ? Carbon::parse($row->ssl_expires_at)->toIso8601String() : null,
                'last_error' => $row->last_error,
                'last_check_at' => $row->last_check_at ? Carbon::parse($row->last_check_at)->toIso8601String() : null,
            ]);
    }

    public function counts(): array
    {
        $rows = DB::connection('pgsql_platform')->table('cms_site_domains')->where('status', '<>', 'retirado')
            ->selectRaw("count(*) filter (where status = 'verificado' and ssl_status = 'emitido') as issued, count(*) filter (where status in ('pendiente_dns', 'error')) as waiting, count(*) filter (where status = 'verificado' and ssl_status = 'error') as failed, count(*) as total")
            ->first();

        return ['total' => (int) ($rows->total ?? 0), 'issued' => (int) ($rows->issued ?? 0), 'waiting' => (int) ($rows->waiting ?? 0), 'failed' => (int) ($rows->failed ?? 0)];
    }

    public function wildcard(): array
    {
        $probe = $this->settings->probe();
        $expires = is_string($probe['expires_at'] ?? null) ? Carbon::parse($probe['expires_at']) : null;
        $values = $this->settings->values();

        return [
            'host' => '*.'.SiteHosts::domain(),
            'probe_host' => $probe['host'] ?? null,
            'checked_at' => $probe['checked_at'] ?? null,
            'ok' => ($probe['ok'] ?? null) === true,
            'expires_at' => $expires?->toIso8601String(),
            'days_left' => $expires === null ? null : (int) floor(now()->diffInDays($expires, false)),
            'error' => $probe['error'] ?? null,
            'mode' => $values['wildcard_mode'],
            'provider' => $values['wildcard_provider'],
            'owner' => $values['wildcard_owner'],
        ];
    }

    public function issues(): array
    {
        $days = $this->settings->alertDays();
        $issues = $this->domains()->take(20)->map(fn (array $row): array => $row['ssl_status'] === 'error'
            ? ['severity' => 'error', 'title' => "No se pudo emitir el certificado de {$row['host']}", 'detail' => $row['tenant'].($row['last_error'] ? ' · '.mb_substr((string) $row['last_error'], 0, 140) : '')]
            : ['severity' => 'warn', 'title' => "El certificado de {$row['host']} vence el ".Carbon::parse($row['ssl_expires_at'])->format('d/m/Y'), 'detail' => $row['tenant'].' · la renovación automática aún no ocurrió'])->all();

        $wildcard = $this->wildcard();

        if ($wildcard['checked_at'] !== null && (! $wildcard['ok'] || ($wildcard['days_left'] !== null && $wildcard['days_left'] <= $days))) {
            $who = $wildcard['mode'] === 'manual' ? 'Renovación manual'.($wildcard['owner'] !== '' ? ' a cargo de '.$wildcard['owner'] : ', sin responsable asignado') : 'Renovación automática por DNS'.($wildcard['provider'] !== '' ? ' ('.$wildcard['provider'].')' : '').': revisa el servidor';
            $issues[] = $wildcard['ok']
                ? ['severity' => $wildcard['days_left'] <= 7 ? 'error' : 'warn', 'title' => "El certificado comodín {$wildcard['host']} vence el ".Carbon::parse($wildcard['expires_at'])->format('d/m/Y'), 'detail' => $who]
                : ['severity' => 'error', 'title' => "No pudimos leer el certificado comodín {$wildcard['host']}", 'detail' => mb_substr((string) $wildcard['error'], 0, 140)];
        }

        return $issues;
    }
}
