<?php

use App\Domain\Shared\Text\ArticleText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function blogImageUpload(string $site, ?UploadedFile $file = null): TestResponse
{
    return test()->post('/api/v1/platform/blog/images', ['site' => $site, 'file' => $file ?? UploadedFile::fake()->image('plaza-mayor.jpg', 1600, 900)], ['Accept' => 'application/json']);
}

function blogPostId(string $slug): string
{
    return (string) DB::connection('pgsql_platform')->table('platform_blog_posts')->where('slug', $slug)->value('id');
}

function blogArticle(array $overrides = []): array
{
    return [...['title' => 'Cusco a pie en un día', 'type' => 'Artículo', 'channel' => 'Web', 'body' => 'Recorrido por San Blas y el mercado.', 'seo_title' => 'Cusco a pie', 'seo_description' => 'Un día caminando por Cusco.'], ...$overrides];
}

beforeEach(function () {
    Storage::fake((string) config('filesystems.default'));
});

it('el conteo de palabras ignora los símbolos de formato, las imágenes y las tablas', function () {
    $body = implode("\n", ['## Qué llevar', '- **Agua** y _bloqueador_', '![Plaza Mayor](imagen:'.Str::uuid7().')', '| Hora | Lugar |', '|---|---|', '| 10:00 | Plaza |', '> Lleva [sencillo](/blog/propinas).', '---']);

    expect(ArticleText::words($body))->toBe(11)
        ->and(ArticleText::plain($body))->not->toContain('**')->not->toContain('imagen:')->not->toContain('|');
});

it('la consola sube imágenes por blog, las sirve en público y solo acepta portadas del mismo blog', function () {
    actingAsPlatform();

    $kipu = blogImageUpload('kipucontrol')->assertCreated()->json('data');
    $rutas = blogImageUpload('rutaslibres')->assertCreated()->json('data.id');
    expect($kipu)->toMatchArray(['width' => 1600, 'height' => 900])
        ->and(blogImageUpload('otro'))->toBeApiError(422)
        ->and(blogImageUpload('kipucontrol', UploadedFile::fake()->create('nota.pdf', 20, 'application/pdf')))->toBeApiError(422);

    $this->get("/api/v1/public/blog/images/{$kipu['id']}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get('/api/v1/public/blog/images/'.Str::uuid7())->assertNotFound();

    $post = blogPostId('como-cotizar-un-paquete-a-cusco-en-10-minutos');
    expect($this->patchJson("/api/v1/platform/landing/posts/{$post}", ['cover_image_id' => $rutas]))->toBeApiError(422, 'BLOG-IMG-02');

    $this->patchJson("/api/v1/platform/landing/posts/{$post}", ['cover_image_id' => $kipu['id'], 'cover_alt' => 'Cotización de un paquete a Cusco'])->assertOk()
        ->assertJsonPath('data.cover_image_id', $kipu['id']);
    expect($this->getJson('/api/v1/public/landing/blog/como-cotizar-un-paquete-a-cusco-en-10-minutos')->assertOk()->json('data.cover'))
        ->toBe(['id' => $kipu['id'], 'alt' => 'Cotización de un paquete a Cusco']);
});

it('la agencia usa imágenes de su galería como portada y no puede borrar las que están en un artículo', function () {
    actingAsSeed('U01');

    $image = $this->post('/api/v1/cms/images', ['file' => UploadedFile::fake()->image('cusco.jpg', 1200, 800)], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $this->get("/api/v1/cms/images/{$image}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    expect($this->postJson('/api/v1/cms/contents', blogArticle(['cover_image_id' => (string) Str::uuid7()])))->toBeApiError(422, 'CMS-BR-07');

    $code = $this->postJson('/api/v1/cms/contents', blogArticle(['cover_image_id' => $image, 'cover_alt' => 'Calle de Cusco', 'body' => "Texto.\n![Calle](imagen:{$image})"]))->assertCreated()->json('data.code');
    expect(rowOf('cms_contents', $code)->cover_alt)->toBe('Calle de Cusco')
        ->and($this->deleteJson("/api/v1/admin/site-design/images/{$image}"))->toBeApiError(422, 'SITE-BR-05');
});
