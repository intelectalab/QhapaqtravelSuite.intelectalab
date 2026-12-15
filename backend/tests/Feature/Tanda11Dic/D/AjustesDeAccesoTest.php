<?php

use App\Domain\Integrations\Mail\PlatformMailTransport;
use App\Domain\Integrations\Mail\SmtpConnector;
use App\Domain\Platform\Support\MailSenderName;
use App\Domain\Platform\Support\OutgoingMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

function tandaDSendThroughPlatform(): Email
{
    $mail = app('mail.manager');
    $transport = new PlatformMailTransport(app(OutgoingMail::class), app(SmtpConnector::class), $mail, 'array');
    $email = (new Email)->from(new Address('no-reply@kipucontrol.com', 'KipuControl'))->to('cliente@correo.pe')->replyTo('ventas@andeshorizonte.pe')->subject('Tu cotización')->text('Hola');
    $email->getHeaders()->addTextHeader(MailSenderName::HEADER, 'Andes Horizonte');
    $transport->send($email);
    $messages = $mail->mailer('array')->getSymfonyTransport()->messages();

    return $messages->last()->getOriginalMessage();
}

it('el correo de una agencia sin SMTP propio sale como «Agencia vía KipuControl» con la dirección de la plataforma', function () {
    actingAsPlatform();
    $this->getJson('/api/v1/platform/settings/mail-sender')->assertOk()->assertJsonPath('data.mode', 'agencia_via');

    $sent = tandaDSendThroughPlatform();

    expect($sent->getFrom()[0]->getName())->toBe('Andes Horizonte vía KipuControl')
        ->and($sent->getFrom()[0]->getAddress())->toBe('no-reply@kipucontrol.com')
        ->and($sent->getReplyTo()[0]->getAddress())->toBe('ventas@andeshorizonte.pe')
        ->and($sent->getHeaders()->has(MailSenderName::HEADER))->toBeFalse();
});

it('el Super Admin elige mostrar solo «KipuControl» y el cambio queda auditado', function () {
    actingAsPlatform();

    $this->putJson('/api/v1/platform/settings/mail-sender', ['mode' => 'plataforma'])->assertOk()->assertJsonPath('data.mode', 'plataforma');
    expect($this->putJson('/api/v1/platform/settings/mail-sender', ['mode' => 'plataforma']))->toBeApiError(422, 'CFG-BR-01')
        ->and($this->putJson('/api/v1/platform/settings/mail-sender', ['mode' => 'otro']))->toBeApiError(422)
        ->and(tandaDPlatformAudit('Configuración de plataforma', 'actualizar', 'Nombre del remitente'))->toBeTrue();

    expect(tandaDSendThroughPlatform()->getFrom()[0]->getName())->toBe('KipuControl');
});

it('el bloqueo por intentos fallidos de la plataforma se configura dentro de sus límites y queda auditado', function () {
    actingAsPlatform();

    $this->getJson('/api/v1/platform/settings/login-lockout')->assertOk()->assertJsonPath('data.notify', true)->assertJsonPath('data.configured', false);
    $this->putJson('/api/v1/platform/settings/login-lockout', ['attempts' => 4, 'minutes' => 20, 'notify' => true])->assertOk()
        ->assertJsonPath('data.attempts', 4)->assertJsonPath('data.minutes', 20)->assertJsonPath('data.configured', true);

    $this->putJson('/api/v1/platform/settings/login-lockout', ['attempts' => 2, 'minutes' => 2000, 'notify' => true])->assertStatus(422)->assertJsonValidationErrors(['attempts', 'minutes']);
    expect(tandaDPlatformAudit('Configuración de plataforma', 'actualizar', 'Intentos antes de bloquear la cuenta'))->toBeTrue()
        ->and(tandaDPlatformAudit('Configuración de plataforma', 'actualizar', 'Minutos de bloqueo'))->toBeTrue();
});
