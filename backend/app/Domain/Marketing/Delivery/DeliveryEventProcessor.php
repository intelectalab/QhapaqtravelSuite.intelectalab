<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Delivery;

use App\Domain\Marketing\Support\CampaignTracking;
use App\Domain\Marketing\Support\DeliveryReceipts;
use App\Domain\Marketing\Support\EmailBlocks;
use App\Domain\Marketing\Support\MarketingMeasurement;
use App\Domain\Marketing\Support\MessageEvents;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class DeliveryEventProcessor
{
    public function __construct(private readonly TenantDatabase $database, private readonly SesEventParser $parser) {}

    public function process(array $message, string $eventKey): array
    {
        $event = $this->parser->parse($message);

        if ($event === null) {
            return ['result' => 'ignorado', 'message' => 'El aviso no es un evento de entrega de correo.'];
        }

        $tenant = DeliveryReceipts::tenantOf($event->messageId, ['mkt_campaign_recipients', 'mkt_automation_enrollments', 'mkt_recovery_attempts', 'notif_pax_messages', 'notif_messages']);
        $base = ['type' => $event->type, 'message_id' => $event->messageId];

        if ($tenant === null) {
            return [...$base, 'result' => 'ignorado', 'message' => 'El correo no pertenece a ningún envío registrado.'];
        }

        return [...$base, ...$this->database->run($tenant, function () use ($event, $eventKey, $message): array {
            $receipts = app(DeliveryReceipts::class);

            if (! $receipts->claim('email', 'ses:'.$eventKey, $message)) {
                return ['result' => 'duplicado'];
            }

            return $this->apply($event, $receipts);
        })];
    }

    private function apply(DeliveryEvent $event, DeliveryReceipts $receipts): array
    {
        $measurement = app(MarketingMeasurement::class);
        $blocks = app(EmailBlocks::class);
        $events = app(MessageEvents::class);
        $found = $this->locate($event->messageId);
        $address = Str::lower((string) ($event->addresses[0] ?? $found['address'] ?? ''));

        if ($found !== null && in_array($event->type, ['delivery', 'bounce', 'complaint'], true)) {
            $events->log($found['source'], $found['id'], $event->type, $event->occurredAt, ['origin' => 'proveedor', 'detail' => $event->detail]);
        }

        $result = match ($event->type) {
            'delivery' => $this->delivered($event, $receipts, $blocks, $address),
            'bounce' => $this->bounced($event, $receipts, $blocks, $measurement, $address),
            'complaint' => $this->complained($event, $receipts, $blocks, $found, $address),
            'reject' => $receipts->apply('failed', $event->messageId, $event->occurredAt, $event->detail),
            default => $this->engagement($event, $events, $measurement, $found),
        };

        return $result ?? ['result' => 'ignorado'];
    }

    private function delivered(DeliveryEvent $event, DeliveryReceipts $receipts, EmailBlocks $blocks, string $address): ?array
    {
        if ($address !== '') {
            $blocks->delivered($address);
        }

        return $receipts->apply('delivered', $event->messageId, $event->occurredAt);
    }

    private function bounced(DeliveryEvent $event, DeliveryReceipts $receipts, EmailBlocks $blocks, MarketingMeasurement $measurement, string $address): ?array
    {
        if ($address === '') {
            return $receipts->apply('bounced', $event->messageId, $event->occurredAt, $event->detail);
        }

        if ($event->permanent) {
            $blocks->hard($address, 'rebote', $event->detail, $event->occurredAt);

            return [...($receipts->apply('bounced', $event->messageId, $event->occurredAt, $event->detail) ?? []), 'blocked' => true];
        }

        $blocked = $blocks->soft($address, $measurement->softBounceLimit(), $event->detail, $event->occurredAt);

        if ($blocked) {
            return [...($receipts->apply('bounced', $event->messageId, $event->occurredAt, $event->detail) ?? []), 'blocked' => true];
        }

        return ['result' => 'rebote_temporal', 'blocked' => false];
    }

    private function complained(DeliveryEvent $event, DeliveryReceipts $receipts, EmailBlocks $blocks, ?array $found, string $address): array
    {
        if ($address !== '') {
            $blocks->hard($address, 'queja', $event->detail, $event->occurredAt);
        }

        $revoked = $found !== null && $found['subject_type'] !== null && $this->revoke($found, $event);

        return ['result' => 'queja', 'blocked' => $address !== '', 'revoked' => $revoked];
    }

    private function engagement(DeliveryEvent $event, MessageEvents $events, MarketingMeasurement $measurement, ?array $found): array
    {
        if ($found === null || $measurement->values()['own_tracking'] !== 'nunca') {
            return ['result' => 'ignorado', 'message' => ProductName::text('Las aperturas y los clics se miden con el seguimiento propio de {producto}.')];
        }

        $automated = CampaignTracking::automated($event->userAgent);
        $events->log($found['source'], $found['id'], $event->type, $event->occurredAt, ['origin' => 'proveedor', 'automated' => $automated, 'detail' => $event->link]);

        if ($automated && ! $measurement->countsAutomatedOpens()) {
            return ['result' => 'automatico'];
        }

        $kind = $event->type === 'click' ? 'clicked' : 'opened';
        $found['source'] === 'campaign'
            ? app(DeliveryReceipts::class)->track($found['id'], $kind, $event->occurredAt)
            : $events->stamp($found['source'], $found['id'], $event->type === 'click' ? ['opened_at', 'clicked_at'] : ['opened_at'], $event->occurredAt);

        return ['result' => 'actualizado'];
    }

    private function locate(string $messageId): ?array
    {
        $recipient = DB::table('mkt_campaign_recipients as r')->join('mkt_campaigns as c', 'c.id', '=', 'r.campaign_id')->where('r.provider_message_id', $messageId)
            ->first(['r.id', 'r.subject_type', 'r.subject_id', 'r.address', 'r.unsubscribed_at', 'c.id as campaign_id', 'c.code']);

        if ($recipient instanceof stdClass) {
            return ['source' => 'campaign', 'id' => (string) $recipient->id, 'subject_type' => (string) $recipient->subject_type, 'subject_id' => (string) $recipient->subject_id, 'address' => (string) $recipient->address, 'campaign_id' => (string) $recipient->campaign_id, 'code' => (string) $recipient->code, 'unsubscribed' => $recipient->unsubscribed_at !== null];
        }

        $enrollment = DB::table('mkt_automation_enrollments as e')->join('mkt_automations as a', 'a.id', '=', 'e.automation_id')->where('e.provider_message_id', $messageId)
            ->first(['e.id', 'e.subject_type', 'e.subject_id', 'e.address', 'a.code']);

        if ($enrollment instanceof stdClass) {
            return ['source' => 'automation', 'id' => (string) $enrollment->id, 'subject_type' => (string) $enrollment->subject_type, 'subject_id' => (string) $enrollment->subject_id, 'address' => (string) $enrollment->address, 'campaign_id' => null, 'code' => (string) $enrollment->code, 'unsubscribed' => false];
        }

        $attempt = DB::table('mkt_recovery_attempts as a')->join('mkt_recovery_flows as f', 'f.id', '=', 'a.flow_id')->where('a.provider_message_id', $messageId)
            ->first(['a.id', 'a.client_id', 'a.to_address', 'f.code']);

        if ($attempt instanceof stdClass) {
            return ['source' => 'recovery', 'id' => (string) $attempt->id, 'subject_type' => $attempt->client_id !== null ? 'client' : null, 'subject_id' => $attempt->client_id !== null ? (string) $attempt->client_id : null, 'address' => (string) $attempt->to_address, 'campaign_id' => null, 'code' => (string) $attempt->code, 'unsubscribed' => false];
        }

        return null;
    }

    private function revoke(array $found, DeliveryEvent $event): bool
    {
        $source = "Queja por correo no deseado ({$found['code']})";
        $revoked = false;
        $consent = DB::table('mkt_consents')->where('subject_type', $found['subject_type'])->where('subject_id', $found['subject_id'])->where('channel', 'email')->lockForUpdate()->first(['id', 'code', 'status']);

        if ($consent !== null && $consent->status !== 'revocado') {
            DB::table('mkt_consents')->where('id', $consent->id)->update(array_filter([
                'status' => 'revocado',
                'revoked_at' => $event->occurredAt,
                'revoke_source' => mb_substr($source, 0, 120),
                'revoke_campaign_id' => $found['campaign_id'],
                'lock_version' => DB::raw('lock_version + 1'),
                'updated_at' => now(),
            ], fn (mixed $value): bool => $value !== null));
            DB::table('mkt_consent_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => app(TenantContext::class)->idOrFail(),
                'consent_id' => $consent->id,
                'event' => 'revocado',
                'source' => mb_substr($source, 0, 120),
                'evidence' => $source.' · '.$event->occurredAt->format('Y-m-d H:i'),
                'occurred_at' => $event->occurredAt,
            ]);
            app(AuditLogger::class)->log('Consentimiento', (string) $consent->code, 'baja_email', 'otorgado', "revocado · {$source}");
            $revoked = true;
        }

        if ($found['source'] === 'campaign' && ! $found['unsubscribed']) {
            DB::table('mkt_campaign_recipients')->where('id', $found['id'])->update(['unsubscribed_at' => $event->occurredAt, 'updated_at' => now()]);
            app(AuditLogger::class)->log('Campaña', $found['code'], 'baja_destinatario', null, $found['address'].' · queja');
            $revoked = true;
        }

        return $revoked;
    }
}
