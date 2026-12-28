<?php

use App\Domain\Documents\Support\AgencyLetterhead;
use App\Domain\Integrations\Mail\MailFrame;
use App\Domain\Integrations\Mail\MailHeaders;
use App\Domain\Platform\Support\ProductLogo;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;

function correoConMembrete(callable $frame): string
{
    $email = MailHeaders::apply((new Email)->from('a@example.com')->to('b@example.com')->subject('Hola')->text('Tu cuenta está lista.'));

    return $frame($email)->toString();
}

it('los correos de la plataforma llevan el logotipo adjunto y no dependen de una imagen externa', function () {
    $raw = correoConMembrete(fn (Email $email): Email => MailFrame::platform($email));

    expect($raw)->toContain('image/png')->and($raw)->toContain('alt=3D"KipuControl"')->and($raw)->not->toContain('src=3D"http');
});

it('el correo de una agencia sin logo propio lleva su nombre, nunca el de la plataforma', function () {
    $raw = withinTenant(tenantA(), fn (): string => correoConMembrete(fn (Email $email): Email => MailFrame::agency($email, 'Andes Viajes', (string) tenantA()->getKey())));

    expect($raw)->toContain('Andes Viajes</strong>')->and($raw)->not->toContain('image/png')->and($raw)->not->toContain('KipuControl');
});

it('un correo con diseño propio no se toca', function () {
    $email = MailFrame::platform((new Email)->html('<p>Diseño propio</p>')->text('x'));

    expect($email->getHtmlBody())->toBe('<p>Diseño propio</p>')->and($email->getAttachments())->toBe([]);
});

it('los documentos de una agencia sin logo llevan el de la plataforma solo en el pie', function () {
    $letterhead = withinTenant(tenantA(), fn (): array => app(AgencyLetterhead::class)->current());

    expect($letterhead['logo'])->toBeNull()->and($letterhead['platform_logo'])->toBe(ProductLogo::dataUri())->and($letterhead['platform_logo'])->toStartWith('data:image/png;base64,');
});

it('el correo que sale por la cola, sin agencia en contexto, lleva el logo propio de la agencia', function () {
    Storage::fake((string) config('filesystems.default'));
    actingAsSeed('U01');
    $image = $this->post('/api/v1/admin/site-design/images', ['file' => UploadedFile::fake()->image('logo.png', 400, 200)], ['Accept' => 'application/json'])->assertCreated()->json('data');
    $data = $this->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
    $this->putJson('/api/v1/admin/site-design/draft', ['design' => [...$data['draft'], 'brand' => [...$data['draft']['brand'], 'logo_light' => $image['id']]], 'lock_version' => $data['lock_version']])->assertOk();
    $this->postJson('/api/v1/admin/site-design/publish', [])->assertOk();
    app(TenantContext::class)->clear();

    $raw = correoConMembrete(fn (Email $email): Email => MailFrame::agency($email, 'Andes Viajes', (string) tenantA()->getKey()));

    expect($raw)->toContain('image/png')->and(quoted_printable_decode($raw))->toContain('alt="Andes Viajes"')->and(app(TenantContext::class)->id())->toBeNull();
});
