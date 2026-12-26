<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\LandingChatKnowledge;
use App\Domain\Landing\Support\LandingLegalRules;
use App\Domain\Landing\Support\LandingLegalTexts;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Shared\Errors\ApiException;
use App\Jobs\NotifyLegalChange;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageLandingLegal
{
    public function __construct(private readonly LandingLegalTexts $texts, private readonly LandingLegalRules $rules, private readonly PlatformSession $session) {}

    public function saveDraft(string $document, array $input, bool $provisional, int $version, PlatformUser $actor): array
    {
        $title = $this->texts->original($document)['title'];
        $content = $this->rules->clean($input);

        $lock = $this->db()->transaction(function () use ($document, $title, $content, $provisional, $version, $actor): int {
            $this->lock($document);
            $draft = $this->texts->draft($document);
            IfMatch::assertMatches($version, (int) ($draft->lock_version ?? 0), 'El borrador');
            $before = $draft === null ? $this->texts->current($document) : [...(array) json_decode((string) $draft->content, true), 'provisional' => (bool) $draft->provisional];
            $changes = $this->differences($before, [...$content, 'provisional' => $provisional]);

            if ($changes === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
            }

            $values = ['content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'provisional' => $provisional, 'updated_by' => $actor->getKey()];

            if ($draft === null) {
                $this->db()->table(LandingLegalTexts::TABLE)->insert(['document' => $document, ...$values]);
            } else {
                $this->db()->table(LandingLegalTexts::TABLE)->where('id', $draft->id)->update([...$values, 'lock_version' => DB::raw('lock_version + 1')]);
            }

            $this->session->log(LandingLegalTexts::ENTITY, $title, $draft === null ? 'crear borrador' : 'editar borrador', null, Str::limit(implode(', ', $changes), 280), $actor);

            return (int) ($draft->lock_version ?? 0) + 1;
        });

        return ['lock_version' => $lock];
    }

    public function discardDraft(string $document, int $version, PlatformUser $actor): void
    {
        $title = $this->texts->original($document)['title'];

        $this->db()->transaction(function () use ($document, $title, $version, $actor): void {
            $this->lock($document);
            $draft = $this->requireDraft($document, $version);
            $this->db()->table(LandingLegalTexts::TABLE)->where('id', $draft->id)->delete();
            $this->session->log(LandingLegalTexts::ENTITY, $title, 'descartar borrador', null, null, $actor);
        });
    }

    public function publish(string $document, array $data, int $lockVersion, PlatformUser $actor): array
    {
        $title = $this->texts->original($document)['title'];
        $change = $data['kind'] === 'cambio';
        $today = LandingLegalTexts::today();
        $effective = $change ? CarbonImmutable::parse($data['effective_on'])->toDateString() : $today->toDateString();
        $minimum = $document === LandingLegalTexts::TERMS ? $today->addDays(LandingLegalTexts::NOTICE_DAYS) : $today;

        if ($change && $effective < $minimum->toDateString()) {
            throw ApiException::unprocessable('LND-LEG-01', $document === LandingLegalTexts::TERMS
                ? 'Los términos prometen avisar con '.LandingLegalTexts::NOTICE_DAYS." días. Elige una fecha desde el {$minimum->format('d/m/Y')}."
                : 'La fecha de vigencia no puede ser anterior a hoy.', ['field' => 'effective_on']);
        }

        $id = $this->db()->transaction(function () use ($document, $title, $data, $effective, $lockVersion, $actor): string {
            $this->lock($document);
            $draft = $this->requireDraft($document, $lockVersion);
            $current = $this->texts->current($document);
            $upcoming = $this->texts->upcoming($document);

            if ($upcoming !== null) {
                throw ApiException::conflict('LND-LEG-02', "La versión {$upcoming['version']} ya está anunciada y aún no rige. Espera a su fecha o retírala antes de publicar otra.");
            }

            if ($this->differences($current, [...(array) json_decode((string) $draft->content, true), 'provisional' => (bool) $draft->provisional]) === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'El borrador es igual a la versión vigente.');
            }

            $last = $this->texts->lastVersion($document);

            if (version_compare($data['version'], $last, '<=')) {
                throw ApiException::unprocessable('VALIDATION_ERROR', "Usa un número mayor que {$last}, la última versión.", ['field' => 'version']);
            }

            $this->db()->table(LandingLegalTexts::TABLE)->where('id', $draft->id)->update([
                'status' => 'publicado',
                'version' => $data['version'],
                'kind' => $data['kind'],
                'note' => $data['note'],
                'effective_on' => $effective,
                'published_at' => now(),
                'published_by' => $actor->getKey(),
                'published_by_name' => mb_substr((string) $actor->name, 0, 160),
                'lock_version' => DB::raw('lock_version + 1'),
            ]);
            $this->session->log(LandingLegalTexts::ENTITY, $title, 'publicar', "Versión {$current['version']}", "Versión {$data['version']} · rige desde el ".CarbonImmutable::parse($effective)->format('d/m/Y')." · {$data['note']}", $actor);

            return (string) $draft->id;
        });

        Cache::forget(LandingChatKnowledge::CACHE_KEY);

        if ($change) {
            NotifyLegalChange::dispatch($id);
        }

        return ['version' => $data['version'], 'effective_on' => $effective, 'notifies' => $change];
    }

    public function withdraw(string $document, string $version, string $reason, PlatformUser $actor): void
    {
        $title = $this->texts->original($document)['title'];

        $id = $this->db()->transaction(function () use ($document, $title, $version, $reason, $actor): string {
            $this->lock($document);
            $upcoming = $this->texts->upcoming($document);

            if ($upcoming === null || $upcoming['version'] !== $version) {
                throw ApiException::conflict('LND-LEG-03', 'Solo se retira una versión anunciada que aún no rige. Para cambiar la vigente, publica otra.');
            }

            $this->db()->table(LandingLegalTexts::TABLE)->where('id', $upcoming['id'])->update(['status' => 'retirado', 'withdrawn_at' => now(), 'withdrawn_reason' => $reason, 'lock_version' => DB::raw('lock_version + 1')]);
            $this->session->log(LandingLegalTexts::ENTITY, $title, 'retirar', "Versión {$version}", $reason, $actor);

            return (string) $upcoming['id'];
        });

        NotifyLegalChange::dispatch($id);
    }

    private function requireDraft(string $document, int $version): object
    {
        $draft = $this->texts->draft($document) ?? throw ApiException::notFound('No hay un borrador de este documento.');
        IfMatch::assertMatches($version, (int) $draft->lock_version, 'El borrador');

        return $draft;
    }

    private function lock(string $document): void
    {
        $this->db()->select('select pg_advisory_xact_lock(hashtext(?))', ["platform_legal_versions:{$document}"]);
    }

    private function differences(array $before, array $after): array
    {
        $sections = fn (array $text): array => array_column($text['sections'], 'body', 'title');
        [$old, $new] = [$sections($before), $sections($after)];
        $edited = array_keys(array_filter($new, fn (string $body, string $title): bool => isset($old[$title]) && $old[$title] !== $body, ARRAY_FILTER_USE_BOTH));

        return array_values(array_filter([
            $before['title'] !== $after['title'] ? 'Título' : null,
            $before['summary'] !== $after['summary'] ? 'Resumen' : null,
            $before['provisional'] !== $after['provisional'] ? ($after['provisional'] ? 'Marcado como provisional' : 'Ya no es provisional') : null,
            ...$edited,
            ...array_map(fn (string $title): string => "{$title} (nuevo)", array_keys(array_diff_key($new, $old))),
            ...array_map(fn (string $title): string => "{$title} (quitado)", array_keys(array_diff_key($old, $new))),
            $edited === [] && count($old) === count($new) && array_diff_key($new, $old) === [] && array_keys($old) !== array_keys($new) ? 'Orden de los apartados' : null,
        ]));
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
