<?php

use App\Domain\Integrations\Adapters\MetaWhatsappChannel;
use App\Domain\Integrations\Adapters\MetaWhatsappCloud;
use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Marketing\Support\DeliveryReceipts;
use App\Domain\Platform\Support\IntegrationSecrets;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function metaSender(): array
{
    return ['account_id' => 'cuenta', 'phone_number_id' => '1098765432', 'access_token' => 'EAAG-token-de-prueba-largo', 'mode' => 'plataforma'];
}

function metaConversationPhone(string $code, string $phone, bool $recent): void
{
    withinTenant(tenantA(), fn () => DB::table('collab_conversations')->where('code', $code)->update(['contact_phone' => $phone, 'last_inbound_at' => $recent ? now()->subHour() : now()->subDays(2)]));
}

it('envía una plantilla aprobada a Meta con sus variables por nombre', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['wa_id' => '51987654321']], 'messages' => [['id' => 'wamid.HBgLNTE5ODc2']]])]);

    $result = withinTenant(tenantA(), fn () => app(MetaWhatsappChannel::class)->send(new OutboundMessage('whatsapp', '+51 987 654 321', null, 'Tu link', 'aviso_pago', ['nombre' => 'Ana', 'monto' => 'S/ 450.00'], 'es', metaSender())));

    expect($result->ok)->toBeTrue()->and($result->externalId)->toBe('wamid.HBgLNTE5ODc2');
    Http::assertSent(function (Request $request): bool {
        return str_ends_with($request->url(), '/1098765432/messages')
            && $request->hasHeader('Authorization', 'Bearer EAAG-token-de-prueba-largo')
            && $request['to'] === '51987654321'
            && $request['type'] === 'template'
            && $request['template']['name'] === 'aviso_pago'
            && $request['template']['components'][0]['parameters'][1] === ['type' => 'text', 'parameter_name' => 'monto', 'text' => 'S/ 450.00'];
    });
});

it('manda texto libre solo dentro de las 24 horas del último mensaje del cliente', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEXTO']]])]);
    metaConversationPhone('CNV-0102', '+51 911 222 333', false);

    $outside = withinTenant(tenantA(), fn () => app(MetaWhatsappChannel::class)->send(new OutboundMessage('whatsapp', '51911222333', null, 'Hola', null, [], 'es', metaSender())));
    expect($outside->ok)->toBeFalse()->and($outside->errorClass)->toBe('permanente');
    Http::assertNothingSent();

    metaConversationPhone('CNV-0102', '+51 911 222 333', true);
    $inside = withinTenant(tenantA(), fn () => app(MetaWhatsappChannel::class)->send(new OutboundMessage('whatsapp', '51911222333', null, 'Hola', null, [], 'es', metaSender())));
    expect($inside->ok)->toBeTrue();
    Http::assertSent(fn (Request $request): bool => $request['type'] === 'text' && $request['text']['body'] === 'Hola');
});

it('traduce los errores de Meta en permanentes o para reintentar', function () {
    Http::fakeSequence('graph.facebook.com/*')
        ->push(['error' => ['code' => 190, 'message' => 'Error validating access token']], 401)
        ->push(['error' => ['code' => 130429, 'message' => 'Rate limit hit']], 400)
        ->push(['error' => ['code' => 131026, 'message' => 'Message undeliverable']], 400)
        ->push([], 503);
    $send = fn () => withinTenant(tenantA(), fn () => app(MetaWhatsappChannel::class)->send(new OutboundMessage('whatsapp', '51987654321', null, null, 'aviso', [], 'es', metaSender())));

    expect($send()->errorClass)->toBe('permanente')
        ->and($send()->errorClass)->toBe('transitorio')
        ->and($send()->message)->toContain('no puede recibir')
        ->and($send()->errorClass)->toBe('transitorio');
});

it('sin número conectado no llama a Meta y pide conectarlo', function () {
    Http::fake();

    $result = withinTenant(tenantA(), fn () => app(MetaWhatsappChannel::class)->send(new OutboundMessage('whatsapp', '51987654321', null, null, 'aviso', [], 'es', null)));

    expect($result->ok)->toBeFalse()->and($result->message)->toContain('Conecta');
    Http::assertNothingSent();
});

it('valida la app, canjea el registro guiado, suscribe la cuenta y lee el número', function () {
    Http::fake([
        'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'EAAG-nuevo', 'token_type' => 'bearer']),
        'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
        'graph.facebook.com/*/1098765432*' => Http::response(['display_phone_number' => '+51 984 000 111', 'verified_name' => 'Andes Travel', 'quality_rating' => 'GREEN']),
        'graph.facebook.com/*/123456789*' => Http::response(['id' => '123456789', 'name' => 'KipuControl']),
    ]);
    $cloud = app(MetaWhatsappCloud::class);

    expect($cloud->verifyApp('123456789', 'secreto-de-la-app-123', 'v21.0')->ok)->toBeTrue()
        ->and($cloud->exchangeSignup('codigo-meta', '123456789', 'secreto-de-la-app-123')->payload['access_token'])->toBe('EAAG-nuevo')
        ->and($cloud->subscribeApp('3000111', 'EAAG-nuevo')->ok)->toBeTrue()
        ->and($cloud->verifyNumber('1098765432', 'EAAG-nuevo')->payload['display_phone'])->toBe('+51 984 000 111');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'oauth/access_token') && $request['client_secret'] === 'secreto-de-la-app-123' && $request['code'] === 'codigo-meta');
});

it('manda la plantilla a revisión con variables por nombre y sus ejemplos', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '594425479261596', 'status' => 'PENDING', 'category' => 'UTILITY'])]);

    $result = app(MetaWhatsappCloud::class)->submitTemplate('3000111', 'EAAG-nuevo', 'aviso_pago', 'es', 'utility', 'Hola {{nombre}}, paga {{monto}}.', ['nombre' => 'Ana Quispe', 'monto' => 'S/ 450.00']);

    expect($result->ok)->toBeTrue()->and($result->status)->toBe('en_revision')->and($result->externalId)->toBe('594425479261596');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/3000111/message_templates')
        && $request['parameter_format'] === 'NAMED'
        && $request['category'] === 'UTILITY'
        && $request['components'][0]['example']['body_text_named_params'][1] === ['param_name' => 'monto', 'example' => 'S/ 450.00']);
});

it('la respuesta de la bandeja sale por el canal y el acuse de Meta la marca entregada y leída', function () {
    actingAsSeed('U04');
    metaConversationPhone('CNV-0102', '+51 987 654 321', true);

    $this->postJson('/api/v1/inbox/conversations/CNV-0102/messages', ['body' => 'Te confirmo la reserva.'], critical())->assertCreated();

    $last = collect(metaMessages('CNV-0102'))->last();
    expect($last->delivery_status)->toBe('enviado')->and($last->external_message_id)->toStartWith('FAKE-MSG-');

    withinTenant(tenantA(), fn () => app(DeliveryReceipts::class)->apply('delivered', $last->external_message_id, now()));
    withinTenant(tenantA(), fn () => app(DeliveryReceipts::class)->apply('opened', $last->external_message_id, now()));
    withinTenant(tenantA(), fn () => app(DeliveryReceipts::class)->apply('delivered', $last->external_message_id, now()));

    expect(collect(metaMessages('CNV-0102'))->last()->delivery_status)->toBe('leido');
    $thread = $this->getJson('/api/v1/inbox/conversations/CNV-0102')->assertOk()->json('data');
    expect(collect($thread['messages'])->last()['delivery'])->toBe('leido');
});

it('si Meta rechaza la respuesta queda como no entregada con el motivo a la vista', function () {
    config(['integrations.drivers.messaging' => 'meta']);
    app()->forgetInstance(MessagingChannel::class);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131026, 'message' => 'Message undeliverable']], 400)]);
    actingAsSeed('U04');
    metaConversationPhone('CNV-0102', '+51 987 654 321', true);
    withinTenant(tenantA(), function (): void {
        $account = DB::table('collab_channel_accounts')->where('channel', 'whatsapp')->orderBy('created_at')->first();
        $values = ['status' => 'activo', 'phone_number_id' => '1098765432', 'connected_at' => now(), 'credentials_encrypted' => IntegrationSecrets::seal(['access_token' => 'EAAG-token-de-prueba-largo'])];
        $account === null
            ? DB::table('collab_channel_accounts')->insert([...$values, 'id' => (string) Str::uuid7(), 'channel' => 'whatsapp', 'name' => 'WhatsApp Business'])
            : DB::table('collab_channel_accounts')->where('id', $account->id)->update($values);
    });

    $this->postJson('/api/v1/inbox/conversations/CNV-0102/messages', ['body' => 'Hola'], critical())->assertCreated();

    $last = collect(metaMessages('CNV-0102'))->last();
    expect($last->delivery_status)->toBe('fallido')->and($last->failure_reason)->toContain('no puede recibir');
    $thread = $this->getJson('/api/v1/inbox/conversations/CNV-0102')->assertOk()->json('data');
    expect(collect($thread['messages'])->last()['failure'])->toContain('no puede recibir');
});

function metaMessages(string $code): array
{
    $id = rowOf('collab_conversations', $code)->id;

    return withinTenant(tenantA(), fn () => DB::table('collab_messages')->where('conversation_id', $id)->orderBy('sent_at')->get()->all());
}
