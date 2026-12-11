<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class CommentModerationNotice
{
    private const KEY = 'landing-comment-notice';

    public function __construct(private readonly QueuedMail $mail) {}

    public static function pending(): int
    {
        return DB::connection('pgsql_platform')->table('platform_blog_comments')->where('status', 'pendiente')->count();
    }

    public static function href(): string
    {
        return '/plataforma/marketing-vitrina/comentarios';
    }

    public function notify(string $postTitle, string $author): int
    {
        $settings = LandingNoticeSettings::comments();
        $users = $this->recipients($settings['recipients']);

        if ($users->isEmpty() || ! Cache::add(self::KEY, true, now()->addMinutes($settings['minutes']))) {
            return 0;
        }

        $pending = self::pending();
        $link = rtrim((string) config('app.frontend_url'), '/').self::href();
        $subject = $pending === 1 ? 'Un comentario del blog espera moderación' : "{$pending} comentarios del blog esperan moderación";
        $body = implode("\n\n", [
            "{$author} comentó en «{$postTitle}».",
            $pending === 1 ? 'Es el único comentario pendiente.' : "En total hay {$pending} comentarios pendientes.",
            "Revísalos en la consola: {$link}",
            'Mientras no los apruebes, no se publican. Si llegan más en los próximos '.$settings['minutes'].' minutos, se suman a este aviso.',
        ]);

        foreach ($users as $user) {
            $this->mail->send((string) $user->email, (string) $user->name, $subject, $body);
        }

        return $users->count();
    }

    private function recipients(string $mode): Collection
    {
        if ($mode === 'nadie') {
            return collect();
        }

        return PlatformUser::query()->where('status', 'activo')->get(['id', 'name', 'email', 'role', 'status'])
            ->filter(fn (PlatformUser $user): bool => $mode === 'super_admin' ? $user->roleName() === PlatformUser::SUPER_ADMIN : $user->hasPlatformPermission('platform.blog.manage'))
            ->values();
    }
}
