<?php

use Illuminate\Support\Facades\DB;

function g2Audited(array $where): bool
{
    return (bool) withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function g2PublishArticle(string $code, array $extra = []): void
{
    withinTenant(tenantA(), fn () => DB::table('cms_contents')->where('code', $code)->update(['status' => 'publicado', 'channel' => 'Web', 'seo_title' => 'Título SEO', 'published_at' => now(), 'valid_from' => null, 'valid_to' => null, ...$extra]));
}

function g2Article(string $code): array
{
    $row = rowOf('cms_contents', $code);

    return ['title' => $row->title, 'type' => $row->type, 'channel' => $row->channel, 'slug' => $row->slug, 'body' => $row->body, 'seo_title' => $row->seo_title, 'seo_description' => $row->seo_description, 'lock_version' => $row->lock_version];
}

it('las categorías del blog se crean, editan, archivan y restauran, y cada paso queda auditado', function () {
    actingAsSeed('U01');

    $category = $this->postJson('/api/v1/cms/categories', ['name' => 'Consejos de viaje', 'name_en' => 'Travel tips', 'description' => 'Antes de viajar'])->assertCreated()->json('data');
    expect($category['slug'])->toBe('consejos-de-viaje')->and($category['archived'])->toBeFalse()->and($category['articles'])->toBe(0);

    expect($this->postJson('/api/v1/cms/categories', ['name' => 'Consejos de viaje']))->toBeApiError(409, 'CMS-CAT-01');
    $this->postJson('/api/v1/cms/categories', ['name' => 'X'])->assertStatus(422)->assertJsonValidationErrors('name');

    $edited = $this->patchJson("/api/v1/cms/categories/{$category['id']}", ['name' => 'Consejos', 'name_en' => 'Tips', 'slug' => 'consejos', 'lock_version' => $category['lock_version']])->assertOk()->json('data');
    expect($edited['slug'])->toBe('consejos')->and($edited['name_en'])->toBe('Tips');
    expect($this->patchJson("/api/v1/cms/categories/{$category['id']}", ['name' => 'Consejos', 'name_en' => 'Tips', 'slug' => 'consejos']))->toBeApiError(422, 'CFG-BR-01');
    expect($this->patchJson("/api/v1/cms/categories/{$category['id']}", ['name' => 'Otra', 'lock_version' => 0]))->toBeApiError(409, 'VERSION_CONFLICT');

    $this->deleteJson("/api/v1/cms/categories/{$category['id']}")->assertOk()->assertJsonPath('data.archived', true);
    expect($this->deleteJson("/api/v1/cms/categories/{$category['id']}"))->toBeApiError(409, 'CMS-CAT-02');
    $this->postJson("/api/v1/cms/categories/{$category['id']}/restore")->assertOk()->assertJsonPath('data.archived', false);
    expect($this->postJson("/api/v1/cms/categories/{$category['id']}/restore"))->toBeApiError(409, 'CMS-CAT-03');

    $list = $this->getJson('/api/v1/cms/categories')->assertOk()->json('data');
    expect(collect($list['items'])->pluck('slug'))->toContain('consejos')->and($list['active'])->toBeGreaterThanOrEqual(1);

    foreach (['crear', 'editar', 'archivar', 'restaurar'] as $action) {
        expect(g2Audited(['entity' => 'Categoría del blog', 'action' => $action]))->toBeTrue();
    }
});

it('el artículo guarda su categoría y su traducción, y el blog público filtra por categoría y responde en inglés', function () {
    actingAsSeed('U01');
    $category = $this->postJson('/api/v1/cms/categories', ['name' => 'Altura', 'name_en' => 'Altitude'])->assertCreated()->json('data');

    $this->patchJson('/api/v1/cms/contents/CMS-03', [...g2Article('CMS-03'), 'category_id' => $category['id']])->assertOk();
    $item = collect($this->getJson('/api/v1/cms/contents?filter[type]=Art%C3%ADculo')->assertOk()->json('data.items'))->firstWhere('code', 'CMS-03');
    expect($item['category']['name'])->toBe('Altura')->and($item['translations'])->toBe([]);
    expect(collect($this->getJson('/api/v1/cms/contents')->json('data.categories'))->pluck('slug'))->toContain('altura');

    $this->patchJson('/api/v1/cms/contents/CMS-03', g2Article('CMS-03'))->assertOk();
    expect(rowOf('cms_contents', 'CMS-03')->category_id)->toBe($category['id']);

    $saved = $this->putJson('/api/v1/cms/contents/CMS-03/translations/en', ['title' => 'Ten tips for altitude sickness', 'seo_title' => 'Altitude tips', 'seo_description' => 'How to enjoy Cusco at altitude.', 'body' => "## Ten tips\n\nDrink water."])->assertOk()->json('data');
    expect($saved['items'][0])->toMatchArray(['locale' => 'en', 'translated' => true, 'title' => 'Ten tips for altitude sickness']);
    expect($this->putJson('/api/v1/cms/contents/CMS-03/translations/en', ['title' => 'Ten tips for altitude sickness', 'seo_title' => 'Altitude tips', 'seo_description' => 'How to enjoy Cusco at altitude.', 'body' => "## Ten tips\n\nDrink water."]))->toBeApiError(422, 'CFG-BR-01');
    expect($this->putJson('/api/v1/cms/contents/CMS-03/translations/pt', ['title' => 'Dez dicas']))->toBeApiError(422, 'CMS-LANG-01');
    expect(g2Audited(['entity' => 'Contenido CMS', 'entity_id' => 'CMS-03', 'action' => 'traducir']))->toBeTrue();

    g2PublishArticle('CMS-03');
    $slug = rowOf('cms_contents', 'CMS-03')->slug;

    $posts = $this->getJson('/api/v1/public/posts?category=altura', siteOf())->assertOk()->json('data');
    expect($posts)->toHaveCount(1)->and($posts[0]['category'])->toBe(['slug' => 'altura', 'name' => 'Altura'])->and($posts[0]['locales'])->toBe(['es', 'en']);
    expect($this->getJson('/api/v1/public/posts?category=otra', siteOf())->assertOk()->json('data'))->toBe([]);
    expect($this->getJson('/api/v1/public/post-categories', siteOf())->assertOk()->json('data'))->toBe([['slug' => 'altura', 'name' => 'Altura', 'description' => null, 'count' => 1]]);

    $english = $this->getJson("/api/v1/public/posts/{$slug}", siteOf('andes', ['X-Site-Locale' => 'en']))->assertOk()->json('data');
    expect($english)->toMatchArray(['title' => 'Ten tips for altitude sickness', 'locale' => 'en', 'locales' => ['es', 'en']])
        ->and($english['category']['name'])->toBe('Altitude')
        ->and($english['body'])->toContain('Drink water')
        ->and($english['seo']['title'])->toBe('Altitude tips');
    expect($this->getJson("/api/v1/public/posts/{$slug}", siteOf())->json('data.title'))->toBe('10 consejos para el mal de altura');

    $this->deleteJson('/api/v1/cms/contents/CMS-03/translations/en')->assertOk()->assertJsonPath('data.items.0.translated', false);
    expect($this->getJson("/api/v1/public/posts/{$slug}", siteOf('andes', ['X-Site-Locale' => 'en']))->json('data'))->toMatchArray(['locale' => 'es', 'locales' => ['es']]);

    $this->deleteJson("/api/v1/cms/categories/{$category['id']}")->assertOk();
    expect($this->getJson('/api/v1/public/posts', siteOf())->json('data.0.category'))->toBeNull()
        ->and($this->getJson('/api/v1/public/post-categories', siteOf())->json('data'))->toBe([]);
    expect($this->patchJson('/api/v1/cms/contents/CMS-03', [...g2Article('CMS-03'), 'category_id' => $category['id']]))->toBeApiError(422, 'CMS-CAT-05');
});

it('Ventas no gestiona categorías ni traducciones del blog', function () {
    actingAsSeed('U03');

    expect($this->getJson('/api/v1/cms/categories'))->toBeApiError(403);
    expect($this->postJson('/api/v1/cms/categories', ['name' => 'Ofertas']))->toBeApiError(403);
    expect($this->putJson('/api/v1/cms/contents/CMS-03/translations/en', ['title' => 'Offers']))->toBeApiError(403);
});

it('las categorías de una agencia no se ven desde otra', function () {
    actingAsSeed('U01');
    $this->postJson('/api/v1/cms/categories', ['name' => 'Privada de A'])->assertCreated();

    expect(withinTenant(tenantB(), fn () => DB::table('cms_categories')->where('slug', 'privada-de-a')->exists()))->toBeFalse()
        ->and(withinTenant(tenantA(), fn () => DB::table('cms_categories')->where('slug', 'privada-de-a')->exists()))->toBeTrue();
});
