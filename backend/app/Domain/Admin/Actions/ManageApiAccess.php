<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Support\ApiDirectory;
use App\Domain\Admin\Support\HookSubscriptions;
use App\Domain\Admin\Support\PgArray;
use App\Domain\Crm\Support\Advisors;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ManageApiAccess
{
    private const HOOK_STATUS = ['pause' => ['active', 'paused', 'pausar'], 'resume' => ['paused', 'active', 'reanudar']];

    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function createKey(array $data, User $actor): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            $limit = $this->limit('api_keys');
            $active = count(DB::table('integration_api_keys')->where('status', 'active')->lockForUpdate()->pluck('id')->all());

            if ($limit !== null && $active >= $limit) {
                throw ApiException::conflict('API-BR-02', "Tu plan permite {$limit} claves activas. Revoca una que ya no uses o mejora el plan.");
            }

            $owner = $this->owner($data);
            $token = "qts_{$data['environment']}_".Str::random(32);
            $prefix = substr($token, 0, strlen("qts_{$data['environment']}_") + 4);
            $code = $this->nextCode('integration_api_keys', 'KEY-', 4);
            DB::table('integration_api_keys')->insert([
                'code' => $code,
                'name' => $data['name'],
                'environment' => $data['environment'],
                'prefix' => $prefix,
                'last4' => substr($token, -4),
                'token_hash' => hash('sha256', $token),
                'scopes' => PgArray::from($data['scopes']),
                'ip_allowlist' => ($data['ips'] ?? []) !== [] ? PgArray::from($data['ips']) : null,
                'expires_at' => $data['expires_at'] ?? null,
                'status' => 'active',
                ...$owner,
                'created_by' => $actor->getKey(),
            ]);
            $this->audit->log('Clave de API', $code, 'crear', null, "{$data['name']} · {$data['environment']} · ".implode(', ', $data['scopes']).' · '.$this->ownerLabel($owner));

            return ['code' => $code, 'token' => $token];
        });
    }

    public function updateKeyOwner(string $code, array $data, User $actor): void
    {
        DB::transaction(function () use ($code, $data): void {
            $key = DB::table('integration_api_keys')->where('code', $code)->lockForUpdate()->first(['id', 'status', 'owner_mode', 'owner_id']) ?? throw ApiException::notFound('La clave no existe.');

            if ($key->status !== 'active') {
                throw ApiException::unprocessable('API-BR-01', 'La clave ya no está activa.');
            }

            $owner = $this->owner($data);
            $before = $this->ownerLabel(['owner_mode' => $key->owner_mode, 'owner_id' => $key->owner_id]);
            $after = $this->ownerLabel($owner);

            if ($before === $after) {
                return;
            }

            DB::table('integration_api_keys')->where('id', $key->id)->update($owner);
            $this->audit->log('Clave de API', $code, 'cambiar_responsable', $before, $after);
        });
    }

    public function updateKey(string $code, array $data, User $actor): void
    {
        DB::transaction(function () use ($code, $data, $actor): void {
            $key = DB::table('integration_api_keys')->where('code', $code)->lockForUpdate()->first(['id', 'status', 'name', 'scopes', 'ip_allowlist']) ?? throw ApiException::notFound('La clave no existe.');

            if ($key->status !== 'active') {
                throw ApiException::unprocessable('API-BR-01', 'La clave ya no está activa: crea una nueva.');
            }

            $scopes = array_values(array_unique($data['scopes']));
            $ips = array_values(array_unique($data['ips'] ?? []));
            $before = $this->keyLabel((string) $key->name, PgArray::parse($key->scopes), PgArray::parse($key->ip_allowlist));
            $after = $this->keyLabel(trim((string) $data['name']), $scopes, $ips);

            if ($before === $after) {
                return;
            }

            DB::table('integration_api_keys')->where('id', $key->id)->update([
                'name' => trim((string) $data['name']),
                'scopes' => PgArray::from($scopes),
                'ip_allowlist' => $ips !== [] ? PgArray::from($ips) : null,
            ]);
            $this->audit->log('Clave de API', $code, 'editar', $before, $after, actor: $actor);
        });
    }

    public function key(string $code): array
    {
        return app(ApiDirectory::class)->keys()->firstWhere('code', $code) ?? throw ApiException::notFound('La clave no existe.');
    }

    private function owner(array $data): array
    {
        $mode = $data['owner_mode'] ?? 'round_robin';

        if ($mode !== 'fixed') {
            return ['owner_mode' => 'round_robin', 'owner_id' => null];
        }

        if (! app(Advisors::class)->has((string) ($data['owner_id'] ?? ''))) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige un asesor activo de la agencia.', ['owner_id' => ['Elige un asesor activo de la agencia.']]);
        }

        return ['owner_mode' => 'fixed', 'owner_id' => (string) $data['owner_id']];
    }

    private function ownerLabel(array $owner): string
    {
        if ($owner['owner_mode'] !== 'fixed') {
            return 'Responsable: reparto por turno';
        }

        return 'Responsable: '.(DB::table('iam_users')->where('id', $owner['owner_id'])->value('name') ?? 'asesor fijo');
    }

    public function revokeKey(string $code, string $reason, User $actor): void
    {
        DB::transaction(function () use ($code, $reason, $actor): void {
            $key = DB::table('integration_api_keys')->where('code', $code)->lockForUpdate()->first(['id', 'status', 'name']) ?? throw ApiException::notFound('La clave no existe.');

            if ($key->status !== 'active') {
                throw ApiException::unprocessable('API-BR-01', 'La clave ya no está activa.');
            }

            DB::table('integration_api_keys')->where('id', $key->id)->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->getKey(), 'revoke_reason' => $reason]);
            $this->audit->log('Clave de API', $code, 'revocar', 'activa', $reason);
            $hooks = DB::table('integration_webhooks')->where('api_key_id', $key->id)->where('status', 'active')->lockForUpdate()->pluck('code');
            DB::table('integration_webhooks')->where('api_key_id', $key->id)->where('status', 'active')
                ->update(['status' => 'disabled', 'disabled_reason' => "Se revocó la clave {$code} que lo suscribió", 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            foreach ($hooks as $hook) {
                $this->audit->log('Webhook', (string) $hook, 'deshabilitar', 'active', "Se revocó la clave {$code}");
            }
        });
    }

    public function createWebhook(array $data, User $actor, array $link = []): array
    {
        $this->assertSafeUrl($data['url']);

        return DB::transaction(function () use ($data, $actor, $link): array {
            $limit = $this->limit('webhooks');
            $count = count(DB::table('integration_webhooks')->where('status', '<>', 'deleted')->lockForUpdate()->pluck('id')->all());

            if ($limit !== null && $count >= $limit) {
                throw ApiException::conflict('API-BR-04', "Tu plan permite {$limit} webhooks.");
            }

            $secret = 'whsec_'.Str::random(32);
            $code = $this->nextCode('integration_webhooks', 'WH-', 4);
            DB::table('integration_webhooks')->insert([
                'code' => $code,
                'url' => $data['url'],
                'description' => $data['description'] ?? null,
                'events' => PgArray::from($data['events']),
                'secret_encrypted' => Crypt::encryptString($secret),
                'secret_prefix' => substr($secret, 0, 10),
                'api_version' => ApiDirectory::API_VERSION,
                'status' => 'active',
                ...$link,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            $this->audit->log('Webhook', $code, isset($link['origin']) ? 'suscribir' : 'crear', null, $data['url'].' · '.implode(', ', $data['events']).(isset($link['origin']) ? ' · '.$link['origin'] : ''));

            return ['code' => $code, 'secret' => $secret];
        });
    }

    public function updateWebhook(string $code, array $data, User $actor): void
    {
        $this->assertSafeUrl($data['url']);

        DB::transaction(function () use ($code, $data, $actor): void {
            $hook = $this->hook($code);
            $events = PgArray::from($data['events']);
            $same = $hook->url === $data['url'] && (string) $hook->description === (string) ($data['description'] ?? '') && PgArray::parse($hook->events) === PgArray::parse($events);

            if ($same) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
            }

            DB::table('integration_webhooks')->where('id', $hook->id)->update(['url' => $data['url'], 'description' => $data['description'] ?? null, 'events' => $events, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Webhook', $code, 'editar', $hook->url.' · '.implode(', ', PgArray::parse($hook->events)), $data['url'].' · '.implode(', ', $data['events']));
        });
    }

    public function status(string $code, string $mode, User $actor): void
    {
        [$from, $to, $action] = self::HOOK_STATUS[$mode] ?? throw ApiException::notFound('La acción no existe.');

        DB::transaction(function () use ($code, $from, $to, $action, $actor): void {
            $hook = $this->hook($code);

            if ($hook->status !== $from && ! ($to === 'active' && $hook->status === 'disabled')) {
                throw ApiException::unprocessable('API-BR-07', $to === 'paused' ? 'El webhook no está activo.' : 'El webhook no está pausado.');
            }

            if ($to === 'active' && ! HookSubscriptions::isLive($hook)) {
                throw ApiException::unprocessable('API-BR-07', 'La clave o la aplicación que suscribió este webhook ya no es válida. Vuelve a conectar la integración para que cree una suscripción nueva.');
            }

            DB::table('integration_webhooks')->where('id', $hook->id)->update(['status' => $to, 'consecutive_failures' => $to === 'active' ? 0 : $hook->consecutive_failures, 'disabled_reason' => null, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Webhook', $code, $action, $hook->status, $to);
        });
    }

    public function deleteWebhook(string $code, User $actor): void
    {
        DB::transaction(function () use ($code, $actor): void {
            $hook = $this->hook($code);
            DB::table('integration_webhooks')->where('id', $hook->id)->update(['status' => 'deleted', 'deleted_at' => now(), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            $this->audit->log('Webhook', $code, 'eliminar', $hook->url, null);
        });
    }

    private function hook(string $code): object
    {
        return DB::table('integration_webhooks')->where('code', $code)->where('status', '<>', 'deleted')->lockForUpdate()->first() ?? throw ApiException::notFound('El webhook no existe.');
    }

    private function limit(string $metric): ?int
    {
        $value = DB::connection('pgsql_platform')->table('plan_limits')->where('plan_id', $this->context->tenant()->plan_id)->where('metric', $metric)->value('value');

        return $value === null ? null : (int) $value;
    }

    private function nextCode(string $table, string $prefix, int $pad): string
    {
        $last = DB::table($table)->where('code', 'like', $prefix.'%')->pluck('code')->map(fn (string $code): int => (int) substr($code, strlen($prefix)))->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), $pad, '0', STR_PAD_LEFT);
    }

    public function assertSafeUrl(string $url): void
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $fail = fn (string $message) => throw ValidationException::withMessages(['url' => $message]);

        if (! str_starts_with($url, 'https://') || $host === '') {
            $fail('La URL debe empezar con https:// (API-BR-05).');
        }

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            $fail('La URL no puede apuntar a una red interna (API-BR-06).');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if ($ips === []) {
            $fail('No pudimos resolver ese dominio. Revisa la dirección.');
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                $fail('La URL no puede apuntar a una red interna (API-BR-06).');
            }
        }
    }

    private function keyLabel(string $name, array $scopes, array $ips): string
    {
        sort($scopes);
        sort($ips);

        return $name.' · '.implode(', ', $scopes).' · '.($ips === [] ? 'cualquier IP' : implode(', ', $ips));
    }
}
