<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Support\PlatformAudit;
use App\Domain\Shared\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LandingLegalTexts
{
    public const ENTITY = 'Textos legales';

    public const TABLE = 'platform_legal_versions';

    public const TERMS = 'terminos';

    public const PRIVACY = 'privacidad';

    public const NOTICE_DAYS = 15;

    private const TIMEZONE = 'America/Lima';

    private ?array $originals = null;

    public function __construct(private readonly PlatformAudit $audit) {}

    public function originals(): array
    {
        return $this->originals ??= (array) json_decode((string) file_get_contents(resource_path('landing/legal.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function original(string $document): array
    {
        return $this->originals()[$document] ?? throw ApiException::notFound('Ese documento no existe.');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    public function current(string $document): array
    {
        $row = $this->effective($document)->first();

        return $row === null ? $this->fromOriginal($document) : $this->fromRow($row);
    }

    public function upcoming(string $document): ?array
    {
        $row = $this->published($document)->where('effective_on', '>', self::today()->toDateString())->orderBy('effective_on')->first();

        return $row === null ? null : $this->fromRow($row);
    }

    public function draft(string $document): ?object
    {
        return $this->db()->table(self::TABLE)->where(['document' => $document, 'status' => 'borrador'])->first();
    }

    public function find(string $document, ?string $version): array
    {
        $current = $this->current($document);
        $upcoming = $this->upcoming($document);
        $text = match (true) {
            $version === null, $version === $current['version'] => $current,
            $version === $this->original($document)['version'] => $this->fromOriginal($document),
            default => $this->fromRow($this->published($document)->where('version', $version)->first() ?? throw ApiException::notFound('Esa versión no existe.')),
        };

        return [
            ...array_diff_key($text, array_flip(['id'])),
            'is_current' => $text['version'] === $current['version'],
            'current_version' => $current['version'],
            'upcoming' => $upcoming === null ? null : array_intersect_key($upcoming, array_flip(['version', 'effective_on', 'note'])),
        ];
    }

    public function status(): array
    {
        return array_map(fn (string $document): array => array_intersect_key($this->current($document), array_flip(['version', 'effective_on', 'provisional'])), array_combine($keys = array_keys($this->originals()), $keys));
    }

    public function overview(bool $canManage): array
    {
        $accepted = $this->acceptances();

        return [
            'documents' => array_map(fn (string $document): array => $this->describe($document, $accepted[$document]), array_keys($this->originals())),
            'notice_days' => self::NOTICE_DAYS,
            'today' => self::today()->toDateString(),
            'recipients' => $this->recipients()->count(),
            'history' => $this->audit->entries([self::ENTITY]),
            'can_manage' => $canManage,
        ];
    }

    public function recipients(): Collection
    {
        return $this->db()->table('tenants')->where('status', '<>', 'cancelado')->orderBy('code')->pluck('id');
    }

    public function versions(string $document): Collection
    {
        return $this->db()->table(self::TABLE)->where('document', $document)->whereIn('status', ['publicado', 'retirado'])->orderByDesc('published_at')->get();
    }

    public function suggestedVersion(string $document): string
    {
        [$major] = explode('.', $this->lastVersion($document));

        return ((int) $major + 1).'.0';
    }

    public function lastVersion(string $document): string
    {
        return $this->versions($document)->pluck('version')->push($this->original($document)['version'])->reduce(fn (string $last, string $version): string => version_compare($version, $last, '>') ? $version : $last, '0');
    }

    private function describe(string $document, array $accepted): array
    {
        $current = $this->current($document);
        $draft = $this->draft($document);
        $original = $this->fromOriginal($document);
        $rows = $this->versions($document)->map(fn (object $row): array => [
            ...array_diff_key($this->fromRow($row), array_flip(['title', 'summary', 'sections'])),
            'status' => $row->status,
            'kind' => $row->kind,
            'published_at' => $row->published_at,
            'published_by' => $row->published_by_name,
            'withdrawn_reason' => $row->withdrawn_reason,
            'notified_at' => $row->notified_at,
            'notified_tenants' => (int) $row->notified_tenants,
        ])->push([...array_diff_key($original, array_flip(['title', 'summary', 'sections'])), 'status' => 'publicado', 'kind' => null, 'published_at' => null, 'published_by' => null, 'withdrawn_reason' => null, 'notified_at' => null, 'notified_tenants' => 0]);

        return [
            'key' => $document,
            'label' => $original['title'],
            'current' => $current,
            'upcoming' => $this->upcoming($document),
            'draft' => $draft === null ? null : [...(array) json_decode((string) $draft->content, true), 'provisional' => (bool) $draft->provisional, 'updated_at' => $draft->updated_at, 'lock_version' => (int) $draft->lock_version],
            'suggested_version' => $this->suggestedVersion($document),
            'versions' => $rows->map(fn (array $row): array => [...$row, 'accepted' => $accepted[$row['version']] ?? 0])->values()->all(),
        ];
    }

    private function acceptances(): array
    {
        $signups = $this->db()->table('tenants')->whereRaw("settings->'signup'->>'terms_version' is not null")
            ->get([DB::raw("settings->'signup'->>'terms_version' as terms"), DB::raw("settings->'signup'->>'privacy_version' as privacy")]);
        $aliases = $this->original(self::TERMS)['aliases'];

        return [
            self::TERMS => $signups->countBy(fn (object $row): string => in_array($row->terms, $aliases, true) ? $this->original(self::TERMS)['version'] : (string) $row->terms)->all(),
            self::PRIVACY => $signups->countBy(fn (object $row): string => (string) ($row->privacy ?? $this->original(self::PRIVACY)['version']))->all(),
        ];
    }

    private function fromOriginal(string $document): array
    {
        return ['id' => null, 'document' => $document, ...array_diff_key($this->original($document), ['aliases' => true]), 'note' => null];
    }

    private function fromRow(object $row): array
    {
        return [
            'id' => $row->id,
            'document' => $row->document,
            'version' => $row->version,
            'provisional' => (bool) $row->provisional,
            'effective_on' => $row->effective_on,
            ...(array) json_decode((string) $row->content, true),
            'note' => $row->note,
        ];
    }

    private function published(string $document): Builder
    {
        $this->original($document);

        return $this->db()->table(self::TABLE)->where(['document' => $document, 'status' => 'publicado']);
    }

    private function effective(string $document): Builder
    {
        return $this->published($document)->where('effective_on', '<=', self::today()->toDateString())->orderByDesc('effective_on')->orderByDesc('published_at');
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
