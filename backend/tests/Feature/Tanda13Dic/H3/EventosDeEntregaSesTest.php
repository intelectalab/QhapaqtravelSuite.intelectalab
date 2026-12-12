<?php

use App\Domain\Integrations\Fake\FakeSnsMessageVerifier;
use App\Domain\Marketing\Support\ContactBook;
use App\Domain\Platform\Support\OutgoingMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const H3_SES_SECRET = 'secreto-ses-h3-de-pruebas-2026';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    app(OutgoingMail::class)->store([], null, null, (string) platformUser()->getKey(), ['ses' => H3_SES_SECRET]);
});

function h3Sns(array $envelope, ?string $signature = null): TestResponse
{
    $envelope = ['TopicArn' => 'arn:aws:sns:us-east-1:123456789012:kipu-ses', 'Timestamp' => '2026-12-13T10:00:00.000Z', 'MessageId' => (string) Str::uuid(), ...$envelope];
    $envelope['Signature'] = $signature ?? FakeSnsMessageVerifier::sign($envelope, H3_SES_SECRET);

    return test()->call('POST', '/api/v1/webhooks/providers/ses', [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_ACCEPT' => 'application/json'], json_encode($envelope));
}

function h3SesEvent(array $event, ?string $messageId = null): TestResponse
{
    return h3Sns(['Type' => 'Notification', 'Message' => json_encode($event), ...($messageId ? ['MessageId' => $messageId] : [])]);
}

function h3Recipient(string $providerMessageId): object
{
    return withinTenant(tenantA(), fn () => DB::table('mkt_campaign_recipients')->where('provider_message_id', $providerMessageId)->first());
}

function h3Bounce(string $messageId, string $address, string $type): array
{
    return ['notificationType' => 'Bounce', 'mail' => ['messageId' => $messageId, 'timestamp' => '2026-12-13T09:59:00.000Z', 'destination' => [$address]], 'bounce' => ['bounceType' => $type, 'bounceSubType' => 'General', 'timestamp' => '2026-12-13T10:00:00.000Z', 'bouncedRecipients' => [['emailAddress' => $address, 'diagnosticCode' => 'smtp; 550 5.1.1 user unknown']]]];
}

it('confirma la suscripción de SNS solo con la firma válida', function () {
    h3Sns(['Type' => 'SubscriptionConfirmation', 'Token' => 'token-1', 'SubscribeURL' => 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription', 'Message' => 'Confirma'])
        ->assertOk()->assertJsonPath('data.result', 'suscripcion_confirmada');

    expect(h3Sns(['Type' => 'SubscriptionConfirmation', 'Token' => 'token-1', 'SubscribeURL' => 'https://sns.example', 'Message' => 'Confirma'], 'firma-falsa'))->toBeApiError(401, 'WEBHOOK_SIGNATURE_INVALID');
});

it('un rebote definitivo marca el destinatario, bloquea la dirección y la saca de la audiencia', function () {
    $recipient = h3Recipient('cmp-0008-004');
    $address = (string) $recipient->address;

    h3SesEvent(h3Bounce('cmp-0008-004', $address, 'Permanent'))->assertOk()->assertJsonPath('data.blocked', true);

    $after = h3Recipient('cmp-0008-004');
    expect($after->status)->toBe('rebotado')
        ->and($after->error)->toContain('550 5.1.1')
        ->and(withinTenant(tenantA(), fn () => DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [Str::lower($address)])->value('reason')))->toBe('rebote')
        ->and(withinTenant(tenantA(), fn () => DB::table('mkt_tracking_events')->where('message_id', $recipient->id)->where('event', 'bounce')->where('origin', 'proveedor')->exists()))->toBeTrue()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Correo bloqueado')->where('action', 'bloquear')->exists()))->toBeTrue();

    $contact = withinTenant(tenantA(), fn () => app(ContactBook::class)->all()->first(fn (array $item): bool => $item['type'] === $recipient->subject_type && $item['id'] === $recipient->subject_id));
    expect($contact['email'])->toBeNull()->and(Str::lower((string) $contact['email_blocked']))->toBe(Str::lower($address));
});

it('los rebotes temporales bloquean al llegar al límite configurado y el mismo aviso no se procesa dos veces', function () {
    $address = (string) h3Recipient('cmp-0008-004')->address;
    $first = (string) Str::uuid();

    h3SesEvent(h3Bounce('cmp-0008-004', $address, 'Transient'), $first)->assertOk()->assertJsonPath('data.result', 'rebote_temporal');
    h3SesEvent(h3Bounce('cmp-0008-004', $address, 'Transient'), $first)->assertOk()->assertJsonPath('data.result', 'duplicado');
    h3SesEvent(h3Bounce('cmp-0008-004', $address, 'Transient'))->assertOk()->assertJsonPath('data.blocked', false);

    $block = withinTenant(tenantA(), fn () => DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [Str::lower($address)])->first());
    expect((int) $block->soft_bounces)->toBe(2)->and($block->blocked_at)->toBeNull();

    h3SesEvent(h3Bounce('cmp-0008-004', $address, 'Transient'))->assertOk()->assertJsonPath('data.blocked', true);
    expect(withinTenant(tenantA(), fn () => DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [Str::lower($address)])->value('blocked_at')))->not->toBeNull()
        ->and(h3Recipient('cmp-0008-004')->status)->toBe('rebotado');
});

it('una queja revoca el consentimiento de correo, da de baja al destinatario y bloquea la dirección', function () {
    $recipient = h3Recipient('cmp-0008-004');
    withinTenant(tenantA(), fn () => DB::table('mkt_consents')->where('subject_type', $recipient->subject_type)->where('subject_id', $recipient->subject_id)->where('channel', 'email')->update(['status' => 'otorgado', 'revoked_at' => null]));

    h3SesEvent(['eventType' => 'Complaint', 'mail' => ['messageId' => 'cmp-0008-004', 'destination' => [$recipient->address]], 'complaint' => ['complainedRecipients' => [['emailAddress' => $recipient->address]], 'complaintFeedbackType' => 'abuse', 'timestamp' => '2026-12-13T10:05:00.000Z']])
        ->assertOk()->assertJsonPath('data.result', 'queja');

    $consent = withinTenant(tenantA(), fn () => DB::table('mkt_consents')->where('subject_type', $recipient->subject_type)->where('subject_id', $recipient->subject_id)->where('channel', 'email')->first());
    expect($consent?->status)->toBe('revocado')
        ->and($consent?->revoke_source)->toContain('Queja')
        ->and(h3Recipient('cmp-0008-004')->unsubscribed_at)->not->toBeNull()
        ->and(withinTenant(tenantA(), fn () => DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [Str::lower((string) $recipient->address)])->value('reason')))->toBe('queja');
});

it('las aperturas de SES no se suman mientras se usa el seguimiento propio y una entrega marca el mensaje', function () {
    $before = h3Recipient('cmp-0008-004');
    withinTenant(tenantA(), fn () => DB::table('mkt_campaign_recipients')->where('id', $before->id)->update(['status' => 'enviado', 'delivered_at' => null, 'opened_at' => null]));

    h3SesEvent(['eventType' => 'Open', 'mail' => ['messageId' => 'cmp-0008-004'], 'open' => ['timestamp' => '2026-12-13T10:06:00.000Z', 'userAgent' => 'Mozilla/5.0 (iPhone)']])
        ->assertOk()->assertJsonPath('data.result', 'ignorado');
    expect(h3Recipient('cmp-0008-004')->opened_at)->toBeNull();

    h3SesEvent(['eventType' => 'Delivery', 'mail' => ['messageId' => 'cmp-0008-004'], 'delivery' => ['timestamp' => '2026-12-13T10:01:00.000Z', 'recipients' => [$before->address]]])->assertOk();
    expect(h3Recipient('cmp-0008-004')->status)->toBe('entregado');
});

it('un aviso de SES de un correo desconocido se ignora sin error', function () {
    h3SesEvent(h3Bounce('no-existe-h3', 'nadie@example.com', 'Permanent'))->assertOk()->assertJsonPath('data.result', 'ignorado');
});
