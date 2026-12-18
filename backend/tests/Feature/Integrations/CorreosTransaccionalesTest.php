<?php

use App\Domain\Integrations\Data\OutboundMessage;
use App\Domain\Integrations\Mail\MailHeaders;
use App\Domain\Integrations\Mail\RoutedMessagingChannel;
use App\Domain\Marketing\Support\CampaignTracking;
use App\Jobs\SendPlainMail;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

function correoEnviado(): Email
{
    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();

    return $messages->last()->getOriginalMessage();
}

it('todo correo sale marcado como transaccional para que el servicio no le agregue su enlace de baja', function () {
    $email = MailHeaders::apply((new Email)->to('a@example.com')->subject('Hola')->text('Cuerpo'));

    expect($email->getHeaders()->get(MailHeaders::TRANSACTIONAL)?->getBodyAsString())->toBe('True')
        ->and($email->getHeaders()->has(MailHeaders::UNSUBSCRIBE))->toBeFalse();
});

it('todo correo en texto plano sale también en HTML para que el pie del servicio se vea como un enlace con nombre', function () {
    $email = MailHeaders::apply((new Email)->to('a@example.com')->subject('Invitación')->text("Hola Ana:\n\nDefine tu contraseña aquí:\nhttps://kipucontrol.com/invitacion/abc"));

    expect($email->getHtmlBody())->toContain('Hola Ana:<br>')
        ->and($email->getHtmlBody())->toContain('<a href="https://kipucontrol.com/invitacion/abc">')
        ->and($email->getHtmlBody())->not->toContain('<img')
        ->and($email->getTextBody())->toContain('https://kipucontrol.com/invitacion/abc');

    $propio = MailHeaders::apply((new Email)->to('a@example.com')->subject('x')->text('y')->html('<p>Diseño propio</p>'));
    expect($propio->getHtmlBody())->toBe('<p>Diseño propio</p>');
});

it('solo las promociones llevan el enlace corto Darse de baja y el encabezado List-Unsubscribe', function () {
    $link = 'https://andes.kipucontrol.com/baja?t=abc123';
    $promo = RoutedMessagingChannel::promotional(new OutboundMessage('email', 'cliente@example.com', 'Ofertas', "Hola\n\nNo quieres más correos: {$link}", variables: ['enlace_baja' => $link]));
    $aviso = RoutedMessagingChannel::promotional(new OutboundMessage('email', 'cliente@example.com', 'Tu voucher', 'Tu voucher está listo.'));

    expect($promo->html)->toContain('>'.CampaignTracking::UNSUBSCRIBE_LABEL.'</a>')
        ->and($promo->html)->toContain('href="'.e($link).'"')
        ->and($promo->html)->not->toContain('>'.e($link).'</a>')
        ->and($promo->body)->toContain($link)
        ->and($aviso->html)->toBeNull()
        ->and(RoutedMessagingChannel::unsubscribe($aviso))->toBeNull();

    $email = MailHeaders::apply((new Email)->to('a@example.com')->subject('x')->text('y'), RoutedMessagingChannel::unsubscribe($promo));
    expect($email->getHeaders()->get(MailHeaders::UNSUBSCRIBE)?->getBodyAsString())->toBe("<{$link}>");
});

it('el enlace de baja de una campaña con seguimiento también queda corto', function () {
    $link = 'https://andes.kipucontrol.com/baja?t=xyz';
    $rendered = "Mira https://andes.kipucontrol.com/tours\n\nBaja: {$link}";
    $prepared = CampaignTracking::prepare((string) str()->uuid(), (string) str()->uuid(), 'Mira https://andes.kipucontrol.com/tours', $rendered);

    $html = CampaignTracking::labelUnsubscribe($prepared['html'], $link);

    expect($html)->toContain('>'.CampaignTracking::UNSUBSCRIBE_LABEL.'</a>')
        ->and($html)->toContain('/api/v1/public/campaigns/click/')
        ->and($html)->toContain('/api/v1/public/campaigns/open/');
});

it('el boletín de la plataforma sale con Darse de baja y los correos administrativos sin enlace de baja', function () {
    config(['mail.default' => 'array']);
    $link = 'https://kipucontrol.com/boletin/baja/tok';

    dispatch_sync(new SendPlainMail('lector@example.com', null, 'Boletín de diciembre', "Hola\n\nSi ya no quieres recibirlo: {$link}", unsubscribe: $link));
    $boletin = correoEnviado();

    expect($boletin->getHtmlBody())->toContain('>'.CampaignTracking::UNSUBSCRIBE_LABEL.'</a>')
        ->and($boletin->getHeaders()->get(MailHeaders::UNSUBSCRIBE)?->getBodyAsString())->toBe("<{$link}>")
        ->and($boletin->getHeaders()->get(MailHeaders::TRANSACTIONAL)?->getBodyAsString())->toBe('True');

    dispatch_sync(new SendPlainMail('usuario@example.com', 'Usuario', 'Restablece tu contraseña', 'Define una nueva aquí: https://kipucontrol.com/restablecer/abc'));
    $reset = correoEnviado();

    expect($reset->getHtmlBody())->toBeNull()
        ->and($reset->getHeaders()->has(MailHeaders::UNSUBSCRIBE))->toBeFalse();
});
