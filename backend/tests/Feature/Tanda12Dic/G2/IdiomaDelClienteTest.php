<?php

use App\Domain\Booking\Actions\ReservationMailer;
use App\Domain\Crm\Support\ClientLocale;
use App\Jobs\SendPlainMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function g2ClientAudited(array $where): bool
{
    return (bool) withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function g2ClientOf(string $reservation): string
{
    return (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('code', $reservation)->value('client_id'));
}

function g2PassengerToken(array $headers = []): string
{
    $email = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations as r')->join('crm_clients as c', 'c.id', '=', 'r.client_id')->where('r.code', 'RES-2026-000347')->value('c.email'));
    test()->postJson('/api/v1/portal/passenger/auth/link', ['email' => $email, 'code' => 'RES-2026-000347'], siteOf('andes', $headers))->assertOk();
    $token = null;
    Queue::assertPushed(SendPlainMail::class, function (SendPlainMail $mail) use (&$token): bool {
        if (preg_match('/token=([A-Za-z0-9]{48})/', $mail->body, $match)) {
            $token = $match[1];
        }

        return true;
    });

    return (string) test()->postJson('/api/v1/portal/passenger/auth/verify', ['token' => $token], siteOf())->assertOk()->json('data.token');
}

it('el idioma del cliente sale de su preferencia y, si no tiene, del ajuste de la agencia (español de fábrica)', function () {
    $client = g2ClientOf('RES-2026-000347');

    withinTenant(tenantA(), function () use ($client): void {
        DB::table('crm_clients')->where('id', $client)->update(['preferred_locale' => null, 'country' => 'Estados Unidos']);
        expect(app(ClientLocale::class)->mode())->toBe('es')->and(app(ClientLocale::class)->forClient($client))->toBe('es');
    });

    mergeTenantSetting('general', ['client_locale' => 'pais']);
    withinTenant(tenantA(), function () use ($client): void {
        expect(app(ClientLocale::class)->forClient($client))->toBe('en');
        DB::table('crm_clients')->where('id', $client)->update(['country' => 'México']);
        expect(app(ClientLocale::class)->forClient($client))->toBe('es');
        DB::table('crm_clients')->where('id', $client)->update(['preferred_locale' => 'en']);
        expect(app(ClientLocale::class)->forClient($client))->toBe('en')
            ->and(app(ClientLocale::class)->forClient(null))->toBe('es')
            ->and(ClientLocale::link('https://x.pe/a?token=1', 'en'))->toBe('https://x.pe/a?token=1&lang=en');
    });
});

it('Configuración guarda el idioma de los correos al cliente y lo audita', function () {
    actingAsSeed('U01');
    $data = $this->getJson('/api/v1/settings')->assertOk()->json('data');
    expect(collect($data['options']['client_locales'])->pluck('value')->all())->toBe(['es', 'en', 'pais']);
    $general = $data['sections']['general'];

    $this->patchJson('/api/v1/settings/general', [...$general['values'], 'client_locale' => 'en', 'lock_version' => $general['lock_version']])->assertOk();
    expect(g2ClientAudited(['entity' => 'Configuración', 'entity_id' => 'general.client_locale', 'action' => 'actualizar']))->toBeTrue();
    expect(withinTenant(tenantA(), fn () => app(ClientLocale::class)->mode()))->toBe('en');

    $this->patchJson('/api/v1/settings/general', [...$general['values'], 'client_locale' => 'fr', 'lock_version' => $general['lock_version'] + 1])->assertStatus(422)->assertJsonValidationErrors('client_locale');
});

it('los correos al cliente salen en su idioma y en español no cambian', function () {
    $client = g2ClientOf('RES-2026-000347');
    $reservation = idOf('booking_reservations', 'RES-2026-000347');
    $agency = tenantA()->commercial_name;
    $send = fn () => withinTenant(tenantA(), fn () => app(ReservationMailer::class)->send($reservation, 'reserva.cancelada.asunto', [['reserva.cancelada.texto', ['title' => 'Cusco clásico']], ['reserva.cancelada.reembolso', ['amount' => 'USD 120.00']], null]));

    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $client)->update(['preferred_locale' => null]));
    $send();
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => $mail->subject === "Tu reserva fue cancelada · {$agency}" && str_contains($mail->body, 'Cancelamos tu viaje Cusco clásico. Te reembolsaremos USD 120.00 en 7 a 15 días hábiles.') && str_contains($mail->body, 'Reserva RES-2026-000347') && str_starts_with($mail->body, 'Hola, '));

    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $client)->update(['preferred_locale' => 'en']));
    $send();
    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => $mail->subject === "Your booking was cancelled · {$agency}" && str_contains($mail->body, 'We cancelled your trip Cusco clásico. We will refund USD 120.00 within 7 to 15 business days.') && str_contains($mail->body, 'Booking RES-2026-000347'));
});

it('el enlace del portal del pasajero sale en inglés si lo pide desde el sitio en inglés', function () {
    $email = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations as r')->join('crm_clients as c', 'c.id', '=', 'r.client_id')->where('r.code', 'RES-2026-000347')->value('c.email'));

    $this->postJson('/api/v1/portal/passenger/auth/link', ['email' => $email, 'code' => 'RES-2026-000347'], siteOf('andes', ['X-Site-Locale' => 'en']))->assertOk();

    Queue::assertPushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => str_starts_with($mail->subject, 'Your trip RES-2026-000347') && str_contains($mail->body, '&lang=en') && str_contains($mail->body, 'It expires in 30 minutes'));
});

it('el pasajero elige el idioma del portal, queda en su ficha y se audita', function () {
    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', g2ClientOf('RES-2026-000347'))->update(['preferred_locale' => null]));
    $auth = ['Authorization' => 'Bearer '.g2PassengerToken()];

    $this->getJson('/api/v1/portal/client/locale', $auth)->assertOk()->assertJsonPath('data.locale', 'es')->assertJsonPath('data.preferred', null);
    $this->putJson('/api/v1/portal/client/locale', ['locale' => 'en'], $auth)->assertOk()->assertJsonPath('data.locale', 'en')->assertJsonPath('data.preferred', 'en');
    expect($this->putJson('/api/v1/portal/client/locale', ['locale' => 'en'], $auth))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/portal/client/locale', ['locale' => 'de'], $auth)->assertStatus(422)->assertJsonValidationErrors('locale');

    expect(withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', g2ClientOf('RES-2026-000347'))->value('preferred_locale')))->toBe('en')
        ->and(g2ClientAudited(['entity' => 'Cliente', 'action' => 'cambiar_idioma']))->toBeTrue();
});

it('el equipo de la agencia no usa el selector de idioma del portal', function () {
    actingAsSeed('U01');

    expect($this->putJson('/api/v1/portal/client/locale', ['locale' => 'en']))->toBeApiError(403);
});
