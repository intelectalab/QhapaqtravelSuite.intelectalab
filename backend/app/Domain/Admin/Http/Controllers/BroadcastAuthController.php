<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Events\NotificationCreated;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class BroadcastAuthController
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'socket_id' => ['required', 'string', 'max:40', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'max:160'],
        ], ['socket_id.*' => 'Falta la conexión en tiempo real.', 'channel_name.*' => 'Indica el canal.']);

        $user = $request->user();
        assert($user instanceof User);
        $own = 'private-'.NotificationCreated::channelName((string) $user->tenant_id, (string) $user->getKey());

        if ($request->input('channel_name') !== $own) {
            throw ApiException::forbidden('SEC-BR-12', 'Solo puedes escuchar tus propios avisos.', []);
        }

        try {
            $response = Broadcast::auth($request);
        } catch (AccessDeniedHttpException) {
            throw ApiException::forbidden('SEC-BR-12', 'Solo puedes escuchar tus propios avisos.', []);
        }

        return response()->json(is_array($response) ? $response : (array) json_decode((string) json_encode($response), true));
    }

    public function config(Request $request): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        $enabled = config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key');

        return response()->json(['data' => [
            'enabled' => (bool) $enabled,
            'channel' => 'private-'.NotificationCreated::channelName((string) $user->tenant_id, (string) $user->getKey()),
            'event' => 'notification.created',
        ]]);
    }
}
