<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Landing\Actions\LandingNewsletter;
use App\Domain\Landing\Support\LandingNoticeSettings;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Mail\QueuedMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class SendLandingNewsletter extends PlatformJob
{
    public const QUEUE = 'notifications';

    public const SETTING = 'landing-newsletter:last';

    protected function run(): string
    {
        $month = $this->today()->subMonthNoOverflow()->startOfMonth();
        $period = $month->format('Y-m');

        if ((PlatformSettings::read(self::SETTING)['period'] ?? null) === $period) {
            return "El boletín de {$this->monthName($month)} ya se envió";
        }

        $settings = LandingNoticeSettings::newsletter();
        $posts = $this->posts($month, $settings['max_posts']);

        if ($posts->isEmpty() && $settings['note'] === '') {
            return ProductName::text("Sin artículos nuevos de {producto} en {$this->monthName($month)}: no se envió el boletín");
        }

        $db = DB::connection('pgsql_platform');
        $subscribers = $db->table('platform_newsletter_subscribers')->where('site', 'kipucontrol')->where('status', 'confirmado')->orderBy('created_at')->get(['id', 'email']);
        $mail = app(QueuedMail::class);
        $subject = ProductName::text("Boletín de {producto} · {$this->monthName($month)}");
        $sent = 0;

        foreach ($subscribers as $subscriber) {
            $email = $this->decrypt((string) $subscriber->email);

            if ($email === null) {
                continue;
            }

            $token = LandingNewsletter::stableToken((string) $subscriber->id);
            $db->table('platform_newsletter_subscribers')->where('id', $subscriber->id)->update(['token_hash' => hash('sha256', $token), 'updated_at' => now()]);
            $mail->send($email, null, $subject, $this->body($posts, $month, LandingNewsletter::link('baja', $token), $settings['note']), LandingNewsletter::link('baja', $token));
            $sent++;
        }

        PlatformSettings::write(self::SETTING, ['period' => $period, 'sent' => $sent, 'posts' => $posts->count(), 'note' => $settings['note'] !== '', 'at' => now()->toIso8601String()], null);

        if ($sent > 0 && $settings['note'] !== '') {
            PlatformSettings::write(LandingNoticeSettings::NEWSLETTER_KEY, [...$settings, 'note' => ''], null);
        }

        return $sent === 0
            ? "Sin suscriptores confirmados: el boletín de {$this->monthName($month)} no tuvo destinatarios"
            : self::plural($sent, 'boletín enviado', 'boletines enviados')." con {$posts->count()} ".($posts->count() === 1 ? 'artículo' : 'artículos')." de {$this->monthName($month)}";
    }

    private function posts(CarbonImmutable $month, int $limit): Collection
    {
        $from = $month->setTimezone('America/Lima')->startOfMonth();

        return DB::connection('pgsql_platform')->table('platform_blog_posts')
            ->where('site', 'kipucontrol')->where('status', 'publicado')
            ->where('published_at', '>=', $from->utc())->where('published_at', '<', $from->addMonth()->utc())
            ->orderByDesc('published_at')->limit($limit)
            ->get(['slug', 'title', 'excerpt', 'published_at']);
    }

    private function body(Collection $posts, CarbonImmutable $month, string $unsubscribe, string $note = ''): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $lines = ['Hola:', ...($note === '' ? [] : ['', $note])];

        if ($posts->isNotEmpty()) {
            $lines = [...$lines, '', "Estos son los artículos que publicamos en {$this->monthName($month)} para agencias de viaje:"];
        }

        foreach ($posts as $post) {
            $lines = [...$lines, '', ProductName::text((string) $post->title), ProductName::text(trim((string) $post->excerpt)), "{$base}/software/blog/{$post->slug}"];
        }

        return implode("\n", [...$lines, '', "Más artículos en {$base}/software/blog", '', ProductName::text('Recibes este correo porque te suscribiste al boletín de {producto}.'), "Si ya no quieres recibirlo: {$unsubscribe}", '', ProductName::text('{producto}')]);
    }

    private function monthName(CarbonImmutable $month): string
    {
        return Carbon::parse($month)->locale('es')->translatedFormat('F Y');
    }

    private function decrypt(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
