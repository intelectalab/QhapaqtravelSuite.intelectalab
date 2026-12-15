<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\ManageHookSubscriptions;
use App\Domain\Admin\Http\Middleware\AuthenticateApiKey;
use App\Domain\Admin\Support\ApiDirectory;
use App\Domain\Admin\Support\HookSubscriptions;
use App\Domain\Crm\Support\ClientLookup;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HookSubscriptionController
{
    public function connection(Request $request, ManageHookSubscriptions $subscriptions): JsonResponse
    {
        return response()->json(['data' => $subscriptions->connection($this->user($request), $this->key($request))]);
    }

    public function store(Request $request, ManageHookSubscriptions $subscriptions): JsonResponse
    {
        $data = $request->validate([
            'target_url' => ['required', 'string', 'max:500', 'url:https'],
            'event' => ['required', 'string', 'in:'.implode(',', array_keys(ApiDirectory::EVENTS))],
            'platform' => ['nullable', 'in:'.implode(',', array_keys(HookSubscriptions::ORIGINS))],
            'label' => ['nullable', 'string', 'max:80'],
        ], [
            'target_url.*' => 'Envía en target_url una URL válida que empiece con https:// (API-BR-05).',
            'event.*' => 'Elige un evento de la lista de eventos de webhooks.',
            'platform.*' => 'La plataforma puede ser api, zapier o make.',
            'label.*' => 'La etiqueta admite hasta 80 caracteres.',
        ]);

        return response()->json(['data' => $subscriptions->subscribe($data, $this->user($request), $this->key($request))], 201);
    }

    public function destroy(Request $request, string $code, ManageHookSubscriptions $subscriptions): JsonResponse
    {
        return response()->json(['data' => $subscriptions->unsubscribe($code, $this->user($request))]);
    }

    public function samples(Request $request, HookSubscriptions $subscriptions): JsonResponse
    {
        $event = (string) $request->query('event', '');

        if (! isset(ApiDirectory::EVENTS[$event])) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige un evento de la lista de eventos de webhooks.', ['event' => ['Elige un evento de la lista de eventos de webhooks.']]);
        }

        return response()->json(['data' => $subscriptions->samples($event)]);
    }

    public function lookup(Request $request, ClientLookup $clients): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:190'],
            'document' => ['nullable', 'string', 'max:20'],
            'doc_type' => ['nullable', 'string', 'max:12'],
        ]);

        if (trim((string) ($data['email'] ?? '')) === '' && trim((string) ($data['document'] ?? '')) === '') {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Busca por correo o por número de documento.', ['email' => ['Busca por correo o por número de documento.']]);
        }

        return response()->json(['data' => $clients->find($this->user($request), $data['email'] ?? null, $data['document'] ?? null, $data['doc_type'] ?? null)]);
    }

    private function key(Request $request): ?array
    {
        $key = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

        return is_array($key) ? $key : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
