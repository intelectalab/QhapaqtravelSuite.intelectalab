<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Support\ApiDirectory;
use App\Domain\Admin\Support\HookSubscriptions;
use App\Domain\Iam\Models\User;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class ManageHookSubscriptions
{
    public function __construct(private readonly ManageApiAccess $access, private readonly TenantContext $context) {}

    public function subscribe(array $data, User $actor, ?array $key): array
    {
        $origin = (string) ($data['platform'] ?? 'api');
        $event = (string) $data['event'];
        $oauth = ($key['code'] ?? null) === 'OAuth';
        $label = trim((string) ($data['label'] ?? ''));
        $created = $this->access->createWebhook([
            'url' => (string) $data['target_url'],
            'events' => [$event],
            'description' => mb_substr(HookSubscriptions::ORIGINS[$origin].' · '.ApiDirectory::EVENTS[$event].($label !== '' ? " · {$label}" : ''), 0, 200),
        ], $actor, [
            'origin' => $origin,
            'api_key_id' => $key !== null && ! $oauth ? $key['id'] : null,
            'oauth_client_id' => $key !== null && $oauth ? $key['id'] : null,
        ]);

        return ['id' => $created['code'], 'event' => $event, 'target_url' => (string) $data['target_url'], 'platform' => $origin, 'secret' => $created['secret']];
    }

    public function unsubscribe(string $code, User $actor): array
    {
        $hook = DB::table('integration_webhooks')->where('code', $code)->where('origin', '<>', 'panel')->first(['code', 'status'])
            ?? throw ApiException::notFound('La suscripción no existe.');

        if ($hook->status !== 'deleted') {
            $this->access->deleteWebhook($code, $actor);
        }

        return ['id' => $code, 'deleted' => true];
    }

    public function connection(User $actor, ?array $key): array
    {
        $tenant = $this->context->tenant();

        return [
            'agency' => (string) ($tenant->commercial_name ?: $tenant->legal_name),
            'product' => ProductName::current()->name(),
            'api_version' => ApiDirectory::API_VERSION,
            'credential' => $key === null ? ['type' => 'session', 'name' => (string) $actor->name, 'scopes' => []] : [
                'type' => ($key['code'] ?? null) === 'OAuth' ? 'oauth' : 'api_key',
                'code' => $key['code'],
                'name' => $key['name'],
                'environment' => $key['environment'],
                'scopes' => $key['scopes'],
            ],
            'events' => collect(ApiDirectory::EVENTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
        ];
    }
}
