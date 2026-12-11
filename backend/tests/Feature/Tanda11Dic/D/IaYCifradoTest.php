<?php

use App\Domain\Growth\Assistant\AssistantRequestPacks;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Shared\Jobs\JobCatalog;
use App\Domain\SiteTemplates\Support\AiCredits;
use App\Domain\SiteTemplates\Support\AiPackExpiry;
use App\Jobs\ExpireAiPacks;
use Illuminate\Encryption\Encrypter;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

function tandaDPlanCode(): string
{
    return (string) DB::connection('pgsql_platform')->table('tenants as t')->join('plans as p', 'p.id', '=', 't.plan_id')->where('t.id', tenantA()->getKey())->value('p.code');
}

it('un paquete de créditos de pago único vence a los 12 meses, una sola vez, y JOB-IA-3 está en el catálogo', function () {
    $pack = DB::connection('pgsql_platform')->table('platform_ai_credit_packs')->where('code', 'IA-CONT-EXTRA-200')->first();
    $purchase = withinTenant(tenantA(), function () use ($pack) {
        app(AiCredits::class)->append('contenido', 'compra_paquete', 200, (string) $pack->id, null, 'Compra de prueba');

        return DB::table('fin_ai_credit_ledger')->where('movement', 'compra_paquete')->where('note', 'Compra de prueba')->first();
    });
    $note = AiPackExpiry::noteFor($pack, (string) $purchase->occurred_at);

    $early = withinTenant(tenantA(), fn () => app(AiPackExpiry::class)->run(now()->addMonths(11)));
    expect(withinTenant(tenantA(), fn () => DB::table('fin_ai_credit_ledger')->where('note', $note)->exists()))->toBeFalse();

    $first = withinTenant(tenantA(), fn () => app(AiPackExpiry::class)->run(now()->addMonths(13)));
    $second = withinTenant(tenantA(), fn () => app(AiPackExpiry::class)->run(now()->addMonths(13)));
    $expired = withinTenant(tenantA(), fn () => DB::table('fin_ai_credit_ledger')->where('movement', 'vencimiento')->where('note', $note)->get());

    expect($expired)->toHaveCount(1)
        ->and((int) $expired[0]->credits)->toBe(-200)
        ->and($first['contenido'] ?? 0)->toBeGreaterThanOrEqual(200)
        ->and($second['contenido'] ?? 0)->toBe(0)
        ->and($early)->toBeArray()
        ->and(JobCatalog::TENANT['JOB-IA-3'])->toMatchArray(['class' => ExpireAiPacks::class, 'cron' => '15 0 * * *']);
});

it('sin paquete a la venta el aviso de cupo agotado no ofrece comprar pedidos', function () {
    $message = withinTenant(tenantA(), fn () => app(AssistantRequestPacks::class)->exhaustedMessage(50));
    $exception = withinTenant(tenantA(), fn () => app(AssistantRequestPacks::class)->exhausted(50));

    expect($message)->not->toContain('paquete')->and($message)->toContain('1 del mes')
        ->and($exception->status)->toBe(429)->and($exception->details)->toBe([]);

    actingAsSeed('U01');
    expect($this->postJson('/api/v1/ai/request-packs/purchase', [], critical()))->toBeApiError(422, 'AI_PACK_INACTIVE')
        ->and($this->getJson('/api/v1/ai/usage')->json('data.pack_offer'))->toBeNull();
});

it('el Super Admin pone a la venta el paquete del plan y la agencia lo compra para ampliar el cupo del mes', function () {
    $plan = tandaDPlanCode();
    actingAsPlatform();
    $packs = $this->getJson('/api/v1/platform/ai/request-packs')->assertOk()->json('data');
    expect(collect($packs)->every(fn (array $pack) => $pack['active'] === false))->toBeTrue();
    $this->putJson("/api/v1/platform/ai/request-packs/{$plan}", ['requests' => 100, 'price' => '49.00', 'active' => true])->assertOk();
    expect($this->putJson("/api/v1/platform/ai/request-packs/{$plan}", ['requests' => 5, 'price' => '0', 'active' => true]))->toBeApiError(422)
        ->and(tandaDPlatformAudit('Paquete de pedidos del asistente', 'editar'))->toBeTrue();

    $message = withinTenant(tenantA(), fn () => app(AssistantRequestPacks::class)->exhaustedMessage(50));
    expect($message)->toContain('100 pedidos extra');

    actingAsSeed('U01');
    $before = $this->getJson('/api/v1/ai/usage')->assertOk()->json('data');
    expect($before['pack_offer']['requests'])->toBe(100);

    $this->postJson('/api/v1/ai/request-packs/purchase', [], critical())->assertCreated()->assertJsonPath('data.extra_this_month', 100);
    $after = $this->getJson('/api/v1/ai/usage')->assertOk()->json('data');

    expect($after['extra'])->toBe(100)
        ->and($before['limit'] === null || $after['limit'] === $before['limit'] + 100)->toBeTrue()
        ->and(tandaDAudit(['entity' => 'Paquete de pedidos del asistente', 'action' => 'comprar']))->toBeTrue();
});

it('cifrado:revisar revisa los adjuntos cifrados y --recifrar los pasa a la clave actual', function () {
    $key = Encrypter::generateKey((string) config('app.cipher'));
    $old = new Encrypter($key, (string) config('app.cipher'));
    $attachment = DB::connection('pgsql_owner')->table('collab_message_attachments')->whereNotNull('storage_path')->orderBy('id')->first();
    $disk = Storage::disk((string) config('filesystems.default'));
    $disk->put($attachment->storage_path, MessageCipher::FILE_PREFIX.$old->encryptString('contenido del adjunto'));
    config(['app.previous_keys' => ['base64:'.base64_encode($key)]]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    $this->artisan('cifrado:revisar', ['--tabla' => ['collab_message_attachments']])->expectsOutputToContain('--recifrar')->assertSuccessful();
    $this->artisan('cifrado:revisar', ['--tabla' => ['collab_message_attachments'], '--recifrar' => true])->expectsOutputToContain('quedaron con la clave actual')->assertSuccessful();

    config(['app.previous_keys' => []]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
    $stored = (string) $disk->get($attachment->storage_path);

    expect(Crypt::decryptString(substr($stored, strlen(MessageCipher::FILE_PREFIX))))->toBe('contenido del adjunto');
    $this->artisan('cifrado:revisar', ['--tabla' => ['collab_message_attachments'], '--sin-archivos' => true])->assertSuccessful();
});
