<?php

use App\Domain\Inbox\Actions\MailboxPolling;
use App\Domain\Integrations\Contracts\MailboxReader;
use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Domain\Landing\Support\CommentModerationNotice;
use App\Domain\Landing\Support\LandingNoticeSettings;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Showcase\Support\ShowcaseBillingPolicy;
use App\Jobs\SendLandingNewsletter;
use App\Jobs\SendPlainMail;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class G1ImapReader implements MailboxReader
{
    public array $since = [];

    public function problem(array $connection): ?string
    {
        return null;
    }

    public function fetch(array $connection, int $afterUid, ?int $uidValidity, string $since, int $limit): array
    {
        $this->since[] = $since;

        return ['uidvalidity' => 9001, 'messages' => []];
    }
}

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    DB::connection('pgsql_platform')->table('platform_settings')->whereIn('key', [LandingNoticeSettings::COMMENTS_KEY, LandingNoticeSettings::NEWSLETTER_KEY, ShowcaseBillingPolicy::KEY, SendLandingNewsletter::SETTING])->delete();
    Cache::forget('landing-comment-notice');
});

function g1PlatformAudit(string $entity): int
{
    return DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', $entity)->count();
}

it('aviso de comentarios: por defecto va a quienes moderan el blog cada 30 minutos; la consola lo cambia y lo audita', function () {
    actingAsPlatform();

    $this->getJson('/api/v1/platform/landing/comment-notice')->assertOk()->assertJsonPath('data.recipients', 'moderadores')->assertJsonPath('data.minutes', 30);
    $this->putJson('/api/v1/platform/landing/comment-notice', ['recipients' => 'super_admin', 'minutes' => 60])->assertOk()->assertJsonPath('data.minutes', 60);

    expect(g1PlatformAudit('Aviso de comentarios del blog'))->toBe(2)
        ->and($this->putJson('/api/v1/platform/landing/comment-notice', ['recipients' => 'super_admin', 'minutes' => 60]))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/landing/comment-notice', ['recipients' => 'todos', 'minutes' => 7])->assertUnprocessable()->assertJsonValidationErrors(['recipients', 'minutes']);
});

it('aviso de comentarios: el correo respeta a quién y la opción «nadie» no envía', function () {
    $moderators = PlatformUser::query()->where('status', 'activo')->get()->filter(fn (PlatformUser $user) => $user->hasPlatformPermission('platform.blog.manage'));
    $mails = fn () => Queue::pushed(SendPlainMail::class, fn (SendPlainMail $job): bool => str_contains($job->subject, 'espera moderación') || str_contains($job->subject, 'esperan moderación'));

    expect(app(CommentModerationNotice::class)->notify('Cómo cotizar Machu Picchu', 'Lucía'))->toBe($moderators->count())
        ->and($mails()->pluck('to')->sort()->values()->all())->toBe($moderators->pluck('email')->map(fn ($email) => (string) $email)->sort()->values()->all());

    Cache::forget('landing-comment-notice');
    DB::connection('pgsql_platform')->table('platform_settings')->updateOrInsert(['key' => LandingNoticeSettings::COMMENTS_KEY], ['value' => json_encode(['recipients' => 'nadie', 'minutes' => 30]), 'updated_at' => now()]);

    expect(app(CommentModerationNotice::class)->notify('Cómo cotizar Machu Picchu', 'Lucía'))->toBe(0);
});

it('boletín: la consola guarda la nota del mes y los artículos por boletín; la nota va al inicio y se borra al enviarse', function () {
    actingAsPlatform();
    $this->getJson('/api/v1/platform/landing/newsletter-settings')->assertOk()->assertJsonPath('data.max_posts', 6)->assertJsonPath('data.note', '');
    $this->putJson('/api/v1/platform/landing/newsletter-settings', ['note' => 'Este mes estrenamos los respaldos diarios.', 'max_posts' => 3])->assertOk()->assertJsonPath('data.max_posts', 3);
    $this->putJson('/api/v1/platform/landing/newsletter-settings', ['note' => null, 'max_posts' => 11])->assertUnprocessable()->assertJsonValidationErrors(['max_posts']);

    expect(g1PlatformAudit('Boletín de KipuControl'))->toBe(2);

    $db = DB::connection('pgsql_platform');
    $this->travelTo(CarbonImmutable::parse('2027-04-01 10:00', 'America/Lima'));
    $db->table('platform_blog_posts')->where('site', 'kipucontrol')->update(['published_at' => CarbonImmutable::parse('2026-01-10 09:00', 'America/Lima')->utc()]);
    $db->table('platform_newsletter_subscribers')->insert(['id' => (string) Str::uuid7(), 'site' => 'kipucontrol', 'email' => Crypt::encryptString('lector.g1@agencia.pe'), 'email_hash' => hash('sha256', 'lector.g1@agencia.pe'), 'source' => 'pie', 'status' => 'confirmado', 'token_hash' => hash('sha256', Str::random(48)), 'consent_text' => 'Acepto', 'confirmation_sent_at' => now(), 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

    (new SendLandingNewsletter)->handle();

    $mine = Queue::pushed(SendPlainMail::class, fn (SendPlainMail $job): bool => $job->to === 'lector.g1@agencia.pe')->first();
    expect($mine)->not->toBeNull()
        ->and($mine->body)->toContain('Este mes estrenamos los respaldos diarios.')
        ->and($mine->body)->not->toContain('Estos son los artículos')
        ->and(LandingNoticeSettings::newsletter())->toBe(['note' => '', 'max_posts' => 3]);
});

it('vitrina: por defecto se cobran las reservas sin marcar; la consola puede hacerlas esperar y lo audita', function () {
    actingAsPlatform();
    $this->getJson('/api/v1/platform/showcase/billing-policy')->assertOk()->assertJsonPath('data.unmarked', 'cobrar');
    $this->putJson('/api/v1/platform/showcase/billing-policy', ['unmarked' => 'esperar'])->assertOk()->assertJsonPath('data.unmarked', 'esperar');

    expect(ShowcaseBillingPolicy::unmarked())->toBe('esperar')
        ->and(g1PlatformAudit('Cobro de la vitrina'))->toBe(1)
        ->and($this->putJson('/api/v1/platform/showcase/billing-policy', ['unmarked' => 'esperar']))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/showcase/billing-policy', ['unmarked' => 'regalar'])->assertUnprocessable()->assertJsonValidationErrors(['unmarked']);
});

it('los ajustes de la consola no se leen sin sesión de consola ni con una sesión de agencia', function () {
    $this->getJson('/api/v1/platform/landing/comment-notice')->assertUnauthorized();
    $this->putJson('/api/v1/platform/landing/newsletter-settings', ['max_posts' => 3])->assertUnauthorized();
    $this->putJson('/api/v1/platform/showcase/billing-policy', ['unmarked' => 'esperar'])->assertUnauthorized();

    actingAsSeed('U01');
    expect($this->getJson('/api/v1/platform/showcase/billing-policy')->status())->toBeIn([401, 403]);
});

it('buzón IMAP: la primera lectura trae 2 días por defecto y la agencia puede elegir otro plazo de la lista', function () {
    withinTenant(tenantA(), function () {
        $section = (array) json_decode((string) (DB::table('sys_settings')->where('section', 'notifications')->value('values') ?? '{}'), true);
        $section[AgencyMailbox::KEY] = ['provider' => 'gmail', 'address' => 'reservas@andes.pe', 'from_name' => 'Andes', 'password' => Crypt::encryptString('clave-app-123'), 'verified_at' => now()->toIso8601String()];
        DB::table('sys_settings')->updateOrInsert(['section' => 'notifications'], ['values' => json_encode($section), 'updated_at' => now()]);
        DB::table('collab_channel_accounts')->where('channel', 'email')->delete();
    });
    $reader = new G1ImapReader;
    app()->instance(MailboxReader::class, $reader);
    actingAsSeed('U01');

    $this->putJson('/api/v1/settings/incoming-mail', ['folder' => 'INBOX'], critical())->assertOk()->assertJsonPath('data.first_days', 2);
    withinTenant(tenantA(), fn () => app(MailboxPolling::class)->poll());
    expect($reader->since[0])->toBe(Carbon::now('America/Lima')->subDays(2)->toDateString());

    $this->putJson('/api/v1/settings/incoming-mail', ['folder' => 'INBOX', 'first_days' => 14], critical())->assertOk()->assertJsonPath('data.first_days', 14);
    withinTenant(tenantA(), fn () => app(MailboxPolling::class)->poll());

    expect($reader->since[1])->toBe(Carbon::now('America/Lima')->subDays(14)->toDateString())
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'correo-entrante')->where('after_value', 'like', '%primera lectura 14 días%')->exists()))->toBeTrue();
    $this->putJson('/api/v1/settings/incoming-mail', ['folder' => 'INBOX', 'first_days' => 5], critical())->assertUnprocessable()->assertJsonValidationErrors(['first_days']);
});
