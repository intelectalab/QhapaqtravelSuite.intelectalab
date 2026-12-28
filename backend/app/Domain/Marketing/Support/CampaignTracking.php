<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use Illuminate\Support\Str;

final class CampaignTracking
{
    public const OPENING = '<!doctype html><html><body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#1f2937">';

    public const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public const KINDS = ['a' => 'automation', 'r' => 'recovery'];

    public const UNSUBSCRIBE_LABEL = 'Darse de baja';

    private const LINK = '~(https?://[^\s<>"\']*[^\s<>"\'.,;:!?)\]])~i';

    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    private const AUTOMATED = '~(bot|crawler|spider|preview|scanner|barracuda|proofpoint|mimecast|symantec|forcepoint|trendmicro|safelinks|urldefense)~i';

    public static function links(string $template): array
    {
        preg_match_all(self::LINK, $template, $matches);

        return array_values(array_unique($matches[1]));
    }

    public static function trackable(string $rendered, array $except = []): array
    {
        return array_values(array_filter(self::links($rendered), fn (string $link): bool => ! in_array($link, $except, true)));
    }

    public static function automated(?string $userAgent): bool
    {
        $agent = trim((string) $userAgent);

        return $agent === '' || $agent === 'Mozilla/5.0' || preg_match(self::AUTOMATED, $agent) === 1;
    }

    public static function openToken(string $tenantId, string $recipientId): string
    {
        return "{$tenantId}.{$recipientId}.".self::sign("open|{$tenantId}|{$recipientId}");
    }

    public static function clickToken(string $tenantId, string $recipientId, int $index): string
    {
        return "{$tenantId}.{$recipientId}.{$index}.".self::sign("click|{$tenantId}|{$recipientId}|{$index}");
    }

    public static function openUrl(string $tenantId, string $recipientId): string
    {
        return self::base().'/open/'.self::openToken($tenantId, $recipientId);
    }

    public static function clickUrl(string $tenantId, string $recipientId, int $index): string
    {
        return self::base().'/click/'.self::clickToken($tenantId, $recipientId, $index);
    }

    public static function messageOpenToken(string $kind, string $tenantId, string $messageId): string
    {
        return "{$kind}.{$tenantId}.{$messageId}.".self::sign("message-open|{$kind}|{$tenantId}|{$messageId}");
    }

    public static function messageClickToken(string $kind, string $tenantId, string $messageId, int $index): string
    {
        return "{$kind}.{$tenantId}.{$messageId}.{$index}.".self::sign("message-click|{$kind}|{$tenantId}|{$messageId}|{$index}");
    }

    public static function messageOpenUrl(string $kind, string $tenantId, string $messageId): string
    {
        return self::messageBase().'/open/'.self::messageOpenToken($kind, $tenantId, $messageId);
    }

    public static function messageClickUrl(string $kind, string $tenantId, string $messageId, int $index): string
    {
        return self::messageBase().'/click/'.self::messageClickToken($kind, $tenantId, $messageId, $index);
    }

    public static function opened(string $token): ?array
    {
        if (preg_match('/^('.self::UUID.')\.('.self::UUID.')\.[0-9a-f]{64}$/', $token, $match) !== 1 || ! Str::isUuid($match[1]) || ! Str::isUuid($match[2])) {
            return null;
        }

        return hash_equals(self::openToken($match[1], $match[2]), $token) ? [$match[1], $match[2]] : null;
    }

    public static function clicked(string $token): ?array
    {
        if (preg_match('/^('.self::UUID.')\.('.self::UUID.')\.(\d{1,4})\.[0-9a-f]{64}$/', $token, $match) !== 1 || ! Str::isUuid($match[1]) || ! Str::isUuid($match[2])) {
            return null;
        }

        return hash_equals(self::clickToken($match[1], $match[2], (int) $match[3]), $token) ? [$match[1], $match[2], (int) $match[3]] : null;
    }

    public static function messageOpened(string $token): ?array
    {
        if (preg_match('/^([ar])\.('.self::UUID.')\.('.self::UUID.')\.[0-9a-f]{64}$/', $token, $match) !== 1 || ! Str::isUuid($match[2]) || ! Str::isUuid($match[3])) {
            return null;
        }

        return hash_equals(self::messageOpenToken($match[1], $match[2], $match[3]), $token) ? [self::KINDS[$match[1]], $match[2], $match[3]] : null;
    }

    public static function messageClicked(string $token): ?array
    {
        if (preg_match('/^([ar])\.('.self::UUID.')\.('.self::UUID.')\.(\d{1,4})\.[0-9a-f]{64}$/', $token, $match) !== 1 || ! Str::isUuid($match[2]) || ! Str::isUuid($match[3])) {
            return null;
        }

        return hash_equals(self::messageClickToken($match[1], $match[2], $match[3], (int) $match[4]), $token) ? [self::KINDS[$match[1]], $match[2], $match[3], (int) $match[4]] : null;
    }

    public static function prepare(string $tenantId, string $recipientId, string $template, string $rendered): array
    {
        return self::wrap(self::links($template), $rendered, fn (int $index): string => self::clickUrl($tenantId, $recipientId, $index), self::openUrl($tenantId, $recipientId));
    }

    public static function prepareMessage(string $kind, string $tenantId, string $messageId, array $links, string $rendered): array
    {
        return self::wrap($links, $rendered, fn (int $index): string => self::messageClickUrl($kind, $tenantId, $messageId, $index), self::messageOpenUrl($kind, $tenantId, $messageId));
    }

    public static function html(string $rendered): string
    {
        return self::wrap([], $rendered, fn (int $index): string => '', null)['html'];
    }

    public static function labelUnsubscribe(string $html, string $unsubscribe): string
    {
        $link = '<a href="'.e($unsubscribe).'">'.e($unsubscribe).'</a>';

        return str_replace($link, '<a href="'.e($unsubscribe).'" style="color:#6b7280;font-size:12px;text-decoration:underline">'.e(self::UNSUBSCRIBE_LABEL).'</a>', $html);
    }

    private static function wrap(array $links, string $rendered, callable $clickUrl, ?string $openUrl): array
    {
        $parts = preg_split(self::LINK, $rendered, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$rendered];
        $text = '';
        $html = '';

        foreach ($parts as $position => $part) {
            if ($position % 2 === 0) {
                $text .= $part;
                $html .= nl2br(e($part), false);

                continue;
            }

            $index = array_search($part, $links, true);
            $target = $index === false ? $part : $clickUrl((int) $index);
            $text .= $target;
            $html .= '<a href="'.e($target).'">'.e($part).'</a>';
        }

        $html = self::OPENING
            .$html
            .($openUrl === null ? '' : '<img src="'.e($openUrl).'" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px">').'</body></html>';

        return ['text' => $text, 'html' => $html];
    }

    private static function base(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/public/campaigns';
    }

    private static function messageBase(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/public/messages';
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', 'campaign-tracking|'.$payload, (string) config('app.key'));
    }
}
