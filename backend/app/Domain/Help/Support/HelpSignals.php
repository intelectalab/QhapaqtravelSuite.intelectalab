<?php

declare(strict_types=1);

namespace App\Domain\Help\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HelpSignals
{
    public const ENTITY = 'Medición de ayuda';

    public const SOURCES = ['centro' => 'Centro de ayuda', 'asistente' => 'Asistente de ayuda'];

    public const PERIODS = [7, 30, 90];

    public const QUICK_EXIT_SECONDS = 10;

    private const MERGE_SECONDS = 120;

    private const LIMITS = ['screens' => 10, 'searches' => 20, 'articles' => 10];

    public function __construct(private readonly AuditLogger $audit) {}

    public function panel(User $user, string $path): bool
    {
        $screen = $this->screenOf($path);

        return $screen !== null && $this->bump($user, 'panel', $screen);
    }

    public function article(User $user, string $slug, int $seconds): bool
    {
        if (! $this->bump($user, 'article_open', $slug)) {
            return false;
        }

        if ($seconds < self::QUICK_EXIT_SECONDS) {
            $this->bump($user, 'article_quick_exit', $slug);
        }

        return true;
    }

    public function zeroSearch(User $user, string $query, string $source): bool
    {
        $text = HelpArticleShape::normalize($query);
        $role = $this->role($user);

        if ($role === null || ! array_key_exists($source, self::SOURCES) || ! self::searchable($text)) {
            return false;
        }

        $earlier = DB::table('help_signals')
            ->where('kind', 'zero_search')
            ->where('day', $this->today())
            ->where('role', $role)
            ->where('source', $source)
            ->where('subject', '<>', $text)
            ->where('updated_at', '>=', now()->subSeconds(self::MERGE_SECONDS))
            ->whereRaw('left(?, length(subject)) = subject', [$text])
            ->get(['id', 'hits']);

        foreach ($earlier as $row) {
            $row->hits > 1
                ? DB::table('help_signals')->where('id', $row->id)->update(['hits' => $row->hits - 1, 'updated_at' => now()])
                : DB::table('help_signals')->where('id', $row->id)->delete();
        }

        return $this->bump($user, 'zero_search', $text, $source);
    }

    public static function searchable(string $text): bool
    {
        $length = mb_strlen($text);

        return $length >= 3 && $length <= 160
            && ! str_contains($text, '@')
            && preg_match('/\d{3,}/', $text) !== 1
            && count(explode(' ', $text)) <= 24;
    }

    public function report(int $days, ?string $role): array
    {
        $since = Carbon::now()->subDays($days - 1)->toDateString();
        $scope = fn (string $kind) => DB::table('help_signals')->where('kind', $kind)->where('day', '>=', $since)->when($role !== null, fn ($query) => $query->where('role', $role));

        $screens = $scope('panel')->groupBy('subject')->selectRaw('subject, sum(hits) as hits')->orderByDesc('hits')->orderBy('subject')->limit(self::LIMITS['screens'])->get();
        $searches = $scope('zero_search')->whereNull('resolved_at')->groupBy('subject')
            ->selectRaw("subject, sum(hits) as hits, max(day) as last_day, string_agg(distinct role, ',') as roles, string_agg(distinct source, ',') as sources")
            ->orderByDesc('hits')->orderByDesc('last_day')->limit(self::LIMITS['searches'])->get();
        $opens = $scope('article_open')->groupBy('subject')->selectRaw('subject, sum(hits) as hits')->pluck('hits', 'subject');
        $quick = $scope('article_quick_exit')->groupBy('subject')->selectRaw('subject, sum(hits) as hits')->pluck('hits', 'subject');
        $articles = $quick->map(fn (mixed $hits, string $slug): array => ['slug' => $slug, 'opens' => max((int) ($opens[$slug] ?? 0), (int) $hits), 'quick' => (int) $hits])
            ->sortBy(fn (array $item): array => [-$item['quick'], -intdiv($item['quick'] * 100, max(1, $item['opens'])), $item['slug']])
            ->take(self::LIMITS['articles'])
            ->values();
        $titles = $this->titles([...$screens->pluck('subject')->all(), ...$articles->pluck('slug')->all()]);
        $labels = $this->roleLabels();

        return [
            'period' => ['days' => $days, 'since' => $since, 'options' => self::PERIODS],
            'role' => $role,
            'roles' => DB::table('help_signals')->where('day', '>=', $since)->distinct()->orderBy('role')->pluck('role')->map(fn (string $value): array => ['value' => $value, 'label' => $labels[$value] ?? $value])->values()->all(),
            'quick_exit_seconds' => self::QUICK_EXIT_SECONDS,
            'totals' => [
                'panel' => (int) $scope('panel')->sum('hits'),
                'zero_search' => (int) $scope('zero_search')->whereNull('resolved_at')->sum('hits'),
                'resolved' => (int) $scope('zero_search')->whereNotNull('resolved_at')->distinct()->count('subject'),
                'article_open' => (int) $opens->sum(),
                'article_quick_exit' => (int) $quick->sum(),
            ],
            'screens' => $screens->map(fn (object $row): array => ['path' => $row->subject, 'title' => $titles['screen'][$row->subject] ?? null, 'hits' => (int) $row->hits])->all(),
            'searches' => $searches->map(fn (object $row): array => [
                'query' => $row->subject,
                'hits' => (int) $row->hits,
                'last_day' => (string) $row->last_day,
                'roles' => collect(explode(',', (string) $row->roles))->filter()->map(fn (string $value): string => $labels[$value] ?? $value)->values()->all(),
                'sources' => collect(explode(',', (string) $row->sources))->filter()->map(fn (string $value): string => self::SOURCES[$value] ?? $value)->values()->all(),
            ])->all(),
            'articles' => $articles->map(fn (array $item): array => [...$item, 'title' => $titles['slug'][$item['slug']] ?? null, 'rate' => (int) round($item['quick'] * 100 / max(1, $item['opens']))])->all(),
        ];
    }

    public function resolve(string $query): int
    {
        $text = HelpArticleShape::normalize($query);
        $count = DB::table('help_signals')->where('kind', 'zero_search')->where('subject', $text)->whereNull('resolved_at')->update(['resolved_at' => now(), 'updated_at' => now()]);

        if ($count === 0) {
            throw ApiException::notFound('Esa búsqueda ya no está en la lista de búsquedas sin resultado.');
        }

        $this->audit->log(self::ENTITY, mb_substr($text, 0, 80), 'atender_busqueda', 'sin resultado', 'atendida');

        return $count;
    }

    private function bump(User $user, string $kind, string $subject, string $source = ''): bool
    {
        $role = $this->role($user);

        if ($role === null || $subject === '') {
            return false;
        }

        DB::statement(
            'insert into help_signals (day, kind, role, subject, source, hits) values (?, ?, ?, ?, ?, 1)
             on conflict (tenant_id, day, kind, role, subject, source) do update set hits = help_signals.hits + 1, resolved_at = null, updated_at = now()',
            [$this->today(), $kind, $role, mb_substr($subject, 0, 160), $source],
        );

        return true;
    }

    private function role(User $user): ?string
    {
        $backoffice = HelpArticleShape::backofficeRoles();

        return $user->getRoleNames()->first(fn (string $role): bool => in_array($role, $backoffice, true));
    }

    private function screenOf(string $path): ?string
    {
        $path = '/'.trim((string) parse_url($path, PHP_URL_PATH), '/');

        return collect(array_keys((array) config('access.routes')))
            ->filter(fn (string $screen): bool => HelpArticleShape::covers($screen, $path))
            ->sortByDesc(fn (string $screen): int => strlen($screen))
            ->first();
    }

    private function today(): string
    {
        return Carbon::now()->toDateString();
    }

    private function titles(array $keys): array
    {
        $rows = DB::table('help_articles')->where('audience', 'agency')->where('status', 'published')
            ->where(fn ($query) => $query->whereIn('slug', $keys)->orWhereIn('screen', $keys))
            ->orderByRaw('tenant_id is null')
            ->get(['slug', 'screen', 'title']);

        return [
            'slug' => $this->first($rows, 'slug'),
            'screen' => $this->first($rows, 'screen'),
        ];
    }

    private function first(Collection $rows, string $key): array
    {
        return $rows->groupBy($key)->map(fn (Collection $group): string => ProductName::text((string) $group->first()->title))->all();
    }

    private function roleLabels(): array
    {
        return DB::table('roles')->whereIn('name', HelpArticleShape::backofficeRoles())->pluck('display_name', 'name')->map(fn (mixed $label): string => (string) $label)->all();
    }
}
