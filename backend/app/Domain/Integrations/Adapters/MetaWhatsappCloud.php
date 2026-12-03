<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Adapters;

use App\Domain\Integrations\Contracts\WhatsappCloud;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Platform\Support\WhatsappWebhook;
use Illuminate\Http\Client\Response;

final class MetaWhatsappCloud implements WhatsappCloud
{
    public const CATEGORIES = ['utility' => 'UTILITY', 'marketing' => 'MARKETING', 'authentication' => 'AUTHENTICATION'];

    public function __construct(private readonly WhatsappWebhook $platform) {}

    public function verifyApp(string $appId, string $appSecret, string $apiVersion): AdapterResult
    {
        $response = MetaGraph::call(fn (): Response => MetaGraph::client()->get(MetaGraph::url($apiVersion, $appId), ['fields' => 'id,name', 'access_token' => "{$appId}|{$appSecret}"]));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        if (! $response->successful() || (string) $response->json('id') !== $appId) {
            return $response->successful() ? AdapterResult::permanent('Meta no reconoció el ID o el secreto de la app.') : MetaGraph::failure($response);
        }

        return AdapterResult::success('ok', $appId, ['name' => (string) $response->json('name', ''), 'api_version' => $apiVersion]);
    }

    public function exchangeSignup(string $code, string $appId, string $appSecret): AdapterResult
    {
        $response = MetaGraph::call(fn (): Response => MetaGraph::client()->get(MetaGraph::url($this->platform->apiVersion(), 'oauth/access_token'), ['client_id' => $appId, 'client_secret' => $appSecret, 'code' => $code]));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        $token = (string) $response->json('access_token', '');

        if (! $response->successful() || $token === '') {
            return $response->successful() ? AdapterResult::permanent('Meta no entregó el acceso. Vuelve a intentarlo desde «Conectar WhatsApp».') : MetaGraph::failure($response);
        }

        return AdapterResult::success('conectado', null, ['access_token' => $token]);
    }

    public function verifyNumber(string $phoneNumberId, string $accessToken): AdapterResult
    {
        $response = MetaGraph::call(fn (): Response => MetaGraph::client($accessToken)->get(MetaGraph::url($this->platform->apiVersion(), $phoneNumberId), ['fields' => 'display_phone_number,verified_name,quality_rating']));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        if (! $response->successful()) {
            return MetaGraph::failure($response);
        }

        return AdapterResult::success('ok', $phoneNumberId, [
            'display_phone' => (string) $response->json('display_phone_number', '') ?: null,
            'verified_name' => (string) $response->json('verified_name', '') ?: null,
            'quality' => (string) $response->json('quality_rating', '') ?: null,
        ]);
    }

    public function subscribeApp(string $wabaId, string $accessToken): AdapterResult
    {
        $response = MetaGraph::call(fn (): Response => MetaGraph::client($accessToken)->post(MetaGraph::url($this->platform->apiVersion(), "{$wabaId}/subscribed_apps")));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        return $response->successful() && $response->json('success') !== false ? AdapterResult::success('suscrita', $wabaId) : MetaGraph::failure($response);
    }

    public function submitTemplate(string $wabaId, string $accessToken, string $name, string $lang, string $category, string $body, array $examples, ?string $templateId = null): AdapterResult
    {
        $component = ['type' => 'BODY', 'text' => $body];

        if ($examples !== []) {
            $component['example'] = ['body_text_named_params' => array_map(fn (string $param, string $example): array => ['param_name' => $param, 'example' => $example], array_keys($examples), array_values($examples))];
        }

        $fields = ['category' => self::CATEGORIES[$category] ?? 'UTILITY', 'components' => [$component]];
        $response = MetaGraph::call(fn (): Response => $templateId !== null && ! str_starts_with($templateId, 'wa_tpl_sbx_')
            ? MetaGraph::client($accessToken)->post(MetaGraph::url($this->platform->apiVersion(), $templateId), $fields)
            : MetaGraph::client($accessToken)->post(MetaGraph::url($this->platform->apiVersion(), "{$wabaId}/message_templates"), ['name' => $name, 'language' => $lang, 'parameter_format' => 'NAMED', ...$fields]));

        if ($response instanceof AdapterResult) {
            return $response;
        }

        if ($templateId !== null && ! str_starts_with($templateId, 'wa_tpl_sbx_') && $response->successful()) {
            return $response->json('success') === false ? AdapterResult::permanent('Meta no aceptó el cambio de la plantilla.') : AdapterResult::success('en_revision', $templateId);
        }

        if (! $response->successful() || blank($response->json('id'))) {
            return $response->successful() ? AdapterResult::permanent('Meta no devolvió el número de la plantilla.') : MetaGraph::failure($response);
        }

        $status = match ((string) $response->json('status')) {
            'APPROVED' => 'aprobada',
            'REJECTED' => 'rechazada',
            default => 'en_revision',
        };

        return AdapterResult::success($status, (string) $response->json('id'), ['category' => (string) $response->json('category', '')]);
    }

    public function healthcheck(): AdapterResult
    {
        if (! $this->platform->ready()) {
            return AdapterResult::permanent('Falta cargar el ID y el secreto de la app de Meta en Integraciones › WhatsApp.');
        }

        return $this->verifyApp($this->platform->appId(), $this->platform->appSecret(), $this->platform->apiVersion());
    }
}
