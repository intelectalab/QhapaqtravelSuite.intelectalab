<?php

use App\Domain\Landing\Support\BlogPreviewToken;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

const TCC_POST = 'como-cotizar-un-paquete-a-cusco-en-10-minutos';

function tccPost(string $site, ?string $status = null): object
{
    return DB::connection('pgsql_platform')->table('platform_blog_posts')->where('site', $site)->when($status, fn ($q) => $q->where('status', $status))->orderBy('slug')->first();
}

function tccTranslation(array $overrides = []): array
{
    return [...['title' => 'How to quote a Cusco package in 10 minutes', 'excerpt' => 'A step by step guide to quoting a full Cusco package without spreadsheets.', 'body' => "## Before you start\n\nGather the travel dates, the group size and the hotel category."], ...$overrides];
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    DB::connection('pgsql_platform')->table('platform_blog_post_translations')->delete();
});

it('vista previa: la consola firma un enlace de 30 minutos para un borrador y el enlace lo muestra sin indexar', function () {
    $draft = DB::connection('pgsql_platform')->table('platform_blog_posts')->insertGetId([
        'slug' => 'borrador-de-vista-previa-tanda-c', 'site' => 'kipucontrol', 'title' => 'Cómo vender rutas al Colca', 'excerpt' => 'Un borrador que todavía no se publica en el blog.',
        'body' => "## Primer paso\n\nArma la ruta.", 'focus_keyword' => 'ruta colca', 'status' => 'borrador', 'category' => 'ventas',
    ]);
    actingAsPlatform();

    $issued = $this->postJson("/api/v1/platform/blog/kipucontrol/posts/{$draft}/preview")->assertCreated()->json('data');
    $draftView = $this->getJson("/api/v1/public/blog-preview/{$issued['token']}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($issued['minutes'])->toBe(BlogPreviewToken::MINUTES)
        ->and($draftView->json('data.status'))->toBe('borrador')
        ->and($draftView->json('data.title'))->toBe('Cómo vender rutas al Colca')
        ->and($draftView->json('data.body'))->toContain('## Primer paso')
        ->and($draftView->headers->get('Cache-Control'))->toContain('no-store')
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Blog KipuControl', 'entity_id' => 'borrador-de-vista-previa-tanda-c', 'action' => 'vista_previa'])->exists())->toBeTrue();

    $this->getJson('/api/v1/public/landing/blog/borrador-de-vista-previa-tanda-c')->assertNotFound();
});

it('vista previa: un enlace alterado o vencido no muestra el borrador', function () {
    $post = tccPost('rutaslibres');
    actingAsPlatform();
    $token = $this->postJson("/api/v1/platform/blog/rutas-libres/posts/{$post->id}/preview")->assertCreated()->json('data.token');
    [$payload, $signature] = explode('.', $token);

    $this->getJson('/api/v1/public/blog-preview/'.$payload.'.'.strrev($signature))->assertNotFound();
    $this->travel(BlogPreviewToken::MINUTES + 1)->minutes();
    $this->getJson("/api/v1/public/blog-preview/{$token}")->assertStatus(422)->assertJsonPath('code', 'BLOG-PREVIEW-01');
});

it('vista previa: sin sesión de consola no se firma y el artículo de otro blog no existe', function () {
    $post = tccPost('kipucontrol');
    $this->postJson("/api/v1/platform/blog/kipucontrol/posts/{$post->id}/preview")->assertUnauthorized();

    actingAsPlatform();
    $this->postJson("/api/v1/platform/blog/rutas-libres/posts/{$post->id}/preview")->assertNotFound();
});

it('idiomas: el inglés y el portugués se agregan sin tocar el español, salen con ?lang y quedan auditados', function () {
    $post = DB::connection('pgsql_platform')->table('platform_blog_posts')->where('slug', TCC_POST)->first();
    actingAsPlatform();

    $saved = $this->putJson("/api/v1/platform/blog/kipucontrol/posts/{$post->id}/translations/en", tccTranslation())->assertOk()->json('data.items');
    $this->putJson("/api/v1/platform/blog/kipucontrol/posts/{$post->id}/translations/en", tccTranslation())->assertStatus(422)->assertJsonPath('code', 'CFG-BR-01');
    $this->putJson("/api/v1/platform/blog/kipucontrol/posts/{$post->id}/translations/fr", tccTranslation())->assertStatus(422)->assertJsonPath('code', 'BLOG-LANG-01');
    $this->putJson("/api/v1/platform/blog/kipucontrol/posts/{$post->id}/translations/pt", tccTranslation(['title' => 'Corto']))->assertStatus(422)->assertJsonValidationErrors('title');

    $spanish = $this->getJson('/api/v1/public/landing/blog/'.TCC_POST)->assertOk()->json('data');
    $english = $this->getJson('/api/v1/public/landing/blog/'.TCC_POST.'?lang=en')->assertOk()->json('data');
    $portuguese = $this->getJson('/api/v1/public/landing/blog/'.TCC_POST.'?lang=pt')->assertOk()->json('data');
    $card = collect($this->getJson('/api/v1/public/landing/blog?site=kipucontrol')->assertOk()->json('data.items'))->firstWhere('slug', TCC_POST);

    expect(collect($saved)->firstWhere('locale', 'en')['translated'])->toBeTrue()
        ->and(collect($saved)->firstWhere('locale', 'pt')['translated'])->toBeFalse()
        ->and($spanish['title'])->toBe($post->title)
        ->and($spanish['locales'])->toBe(['es', 'en'])
        ->and($english['title'])->toBe('How to quote a Cusco package in 10 minutes')
        ->and($english['locale'])->toBe('en')
        ->and($english['body'])->toContain('Before you start')
        ->and($portuguese['locale'])->toBe('es')
        ->and($portuguese['title'])->toBe($post->title)
        ->and($card['locales'])->toBe(['es', 'en'])
        ->and(DB::connection('pgsql_platform')->table('platform_blog_posts')->where('id', $post->id)->value('title'))->toBe($post->title)
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Blog KipuControl', 'entity_id' => TCC_POST, 'action' => 'traducir'])->exists())->toBeTrue();

    $this->deleteJson("/api/v1/platform/blog/kipucontrol/posts/{$post->id}/translations/en")->assertOk();
    expect($this->getJson('/api/v1/public/landing/blog/'.TCC_POST)->json('data.locales'))->toBe(['es'])
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Blog KipuControl', 'entity_id' => TCC_POST, 'action' => 'quitar_traduccion'])->exists())->toBeTrue();
});

it('idiomas: Rutas Libres también publica su traducción y la lista avisa qué idiomas tiene', function () {
    $post = tccPost('rutaslibres', 'publicado');
    actingAsPlatform();
    $this->putJson("/api/v1/platform/blog/rutas-libres/posts/{$post->id}/translations/pt", tccTranslation(['title' => 'Guia para caminhar por Lima', 'excerpt' => 'Os melhores bairros de Lima para conhecer a pé com guias locais.']))->assertOk();

    $portuguese = $this->getJson("/api/v1/showcase/posts/{$post->slug}?lang=pt")->assertOk()->json('data');
    $listed = collect($this->getJson('/api/v1/showcase/posts')->assertOk()->json('data'))->firstWhere('slug', $post->slug);

    expect($portuguese['title'])->toBe('Guia para caminhar por Lima')
        ->and($portuguese['locales'])->toBe(['es', 'pt'])
        ->and($listed['locales'])->toBe(['es', 'pt']);
});
