<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Support\PlatformSettings;

final class LandingNoticeSettings
{
    public const COMMENTS_KEY = 'landing_comment_notice';

    public const NEWSLETTER_KEY = 'landing_newsletter_settings';

    public const RECIPIENTS = [
        'moderadores' => 'Quienes moderan el blog',
        'super_admin' => 'Solo los Super Admin',
        'nadie' => 'Nadie: solo la campana de la consola',
    ];

    public const MINUTES = [15, 30, 60, 180, 720];

    public const COMMENT_DEFAULTS = ['recipients' => 'moderadores', 'minutes' => 30];

    public const NOTE_MAX = 1000;

    public const MAX_POSTS = 10;

    public const NEWSLETTER_DEFAULTS = ['note' => '', 'max_posts' => 6];

    public static function comments(): array
    {
        $raw = PlatformSettings::read(self::COMMENTS_KEY);
        $recipients = (string) ($raw['recipients'] ?? self::COMMENT_DEFAULTS['recipients']);
        $minutes = (int) ($raw['minutes'] ?? self::COMMENT_DEFAULTS['minutes']);

        return [
            'recipients' => array_key_exists($recipients, self::RECIPIENTS) ? $recipients : self::COMMENT_DEFAULTS['recipients'],
            'minutes' => in_array($minutes, self::MINUTES, true) ? $minutes : self::COMMENT_DEFAULTS['minutes'],
        ];
    }

    public static function newsletter(): array
    {
        $raw = PlatformSettings::read(self::NEWSLETTER_KEY);
        $max = (int) ($raw['max_posts'] ?? self::NEWSLETTER_DEFAULTS['max_posts']);

        return [
            'note' => mb_substr(trim((string) ($raw['note'] ?? '')), 0, self::NOTE_MAX),
            'max_posts' => $max >= 1 && $max <= self::MAX_POSTS ? $max : self::NEWSLETTER_DEFAULTS['max_posts'],
        ];
    }

    public static function commentsSummary(): array
    {
        return [
            ...self::comments(),
            'options' => [
                'recipients' => collect(self::RECIPIENTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                'minutes' => array_map(fn (int $minutes): array => ['value' => (string) $minutes, 'label' => self::minutesLabel($minutes)], self::MINUTES),
            ],
            'defaults' => self::COMMENT_DEFAULTS,
        ];
    }

    public static function newsletterSummary(): array
    {
        $last = PlatformSettings::read('landing-newsletter:last');

        return [
            ...self::newsletter(),
            'limit' => self::MAX_POSTS,
            'note_max' => self::NOTE_MAX,
            'defaults' => self::NEWSLETTER_DEFAULTS,
            'last' => isset($last['period']) ? ['period' => (string) $last['period'], 'sent' => (int) ($last['sent'] ?? 0), 'posts' => (int) ($last['posts'] ?? 0), 'at' => $last['at'] ?? null] : null,
        ];
    }

    public static function minutesLabel(int $minutes): string
    {
        return $minutes < 60 ? "Cada {$minutes} minutos" : ($minutes === 60 ? 'Cada hora' : 'Cada '.intdiv($minutes, 60).' horas');
    }
}
