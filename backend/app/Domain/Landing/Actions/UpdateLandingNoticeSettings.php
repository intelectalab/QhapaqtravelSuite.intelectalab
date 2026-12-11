<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\LandingNoticeSettings;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateLandingNoticeSettings
{
    public const COMMENTS_ENTITY = 'Aviso de comentarios del blog';

    public const NEWSLETTER_ENTITY = 'Boletín de KipuControl';

    public function __construct(private readonly PlatformSession $session) {}

    public function comments(array $data, PlatformUser $actor): array
    {
        $before = LandingNoticeSettings::comments();
        $after = ['recipients' => (string) $data['recipients'], 'minutes' => (int) $data['minutes']];

        $this->save(LandingNoticeSettings::COMMENTS_KEY, self::COMMENTS_ENTITY, [
            'destinatarios' => [LandingNoticeSettings::RECIPIENTS[$before['recipients']], LandingNoticeSettings::RECIPIENTS[$after['recipients']]],
            'frecuencia' => [LandingNoticeSettings::minutesLabel($before['minutes']), LandingNoticeSettings::minutesLabel($after['minutes'])],
        ], $after, $actor);

        return LandingNoticeSettings::commentsSummary();
    }

    public function newsletter(array $data, PlatformUser $actor): array
    {
        $before = LandingNoticeSettings::newsletter();
        $after = ['note' => trim((string) ($data['note'] ?? '')), 'max_posts' => (int) $data['max_posts']];

        $this->save(LandingNoticeSettings::NEWSLETTER_KEY, self::NEWSLETTER_ENTITY, [
            'nota del mes' => [self::note($before['note']), self::note($after['note'])],
            'artículos por boletín' => [(string) $before['max_posts'], (string) $after['max_posts']],
        ], $after, $actor);

        return LandingNoticeSettings::newsletterSummary();
    }

    private function save(string $key, string $entity, array $pairs, array $value, PlatformUser $actor): void
    {
        $changes = array_filter($pairs, fn (array $pair): bool => $pair[0] !== $pair[1]);

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($key, $entity, $changes, $value, $actor): void {
            PlatformSettings::write($key, $value, (string) $actor->getKey());

            foreach ($changes as $field => [$old, $new]) {
                $this->session->log($entity, $field, 'actualizar', $old, $new, $actor);
            }
        });
    }

    private static function note(string $note): string
    {
        return $note === '' ? 'sin nota' : mb_substr($note, 0, 120).(mb_strlen($note) > 120 ? '…' : '');
    }
}
