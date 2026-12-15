<?php

declare(strict_types=1);

namespace App\Domain\Help\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class FirstSteps
{
    public const ENTITY = 'Primeros pasos';

    public function __construct(private readonly HelpLibrary $library, private readonly AuditLogger $audit) {}

    public function for(User $user): ?array
    {
        if ($this->closed($user)) {
            return null;
        }

        $steps = $this->steps($user);

        if ($steps === []) {
            return null;
        }

        $done = $this->done($user, $steps);

        if (count($done) === count($steps)) {
            $this->mark($user, 'completed_at');

            return null;
        }

        return [
            'steps' => collect($steps)->map(fn (array $step, string $key): array => [
                'key' => $key,
                'title' => $step['title'],
                'hint' => $step['hint'],
                'href' => $step['href'],
                'help' => $this->help($user, (string) ($step['help'] ?? '')),
                'done' => in_array($key, $done, true),
            ])->values()->all(),
            'done' => count($done),
            'total' => count($steps),
        ];
    }

    public function dismiss(User $user): void
    {
        if ($this->closed($user)) {
            return;
        }

        $this->mark($user, 'dismissed_at');
        $this->audit->log(self::ENTITY, (string) ($user->code ?? $user->getKey()), 'descartar', 'visible', 'descartada');
    }

    private function steps(User $user): array
    {
        $catalog = (array) config('first_steps.steps');
        $keys = collect($user->getRoleNames())
            ->flatMap(fn (string $role): array => (array) config("first_steps.roles.{$role}", []))
            ->unique()
            ->filter(fn (string $key): bool => isset($catalog[$key]))
            ->values();
        $reachable = $this->library->reachable($user, $keys->map(fn (string $key): string => $catalog[$key]['href'])->unique()->values()->all());

        return $keys
            ->filter(fn (string $key): bool => in_array($catalog[$key]['href'], $reachable, true))
            ->take((int) config('first_steps.max', 6))
            ->mapWithKeys(fn (string $key): array => [$key => $catalog[$key]])
            ->all();
    }

    private function done(User $user, array $steps): array
    {
        $pairs = collect($steps)->flatMap(fn (array $step): array => $step['audit']);
        $found = DB::table('audit_events')
            ->where('actor_id', (string) $user->getKey())
            ->whereIn('entity', $pairs->pluck(0)->unique()->values()->all())
            ->whereIn('action', $pairs->pluck(1)->flatten()->unique()->values()->all())
            ->distinct()
            ->get(['entity', 'action'])
            ->map(fn (object $row): string => "{$row->entity}|{$row->action}")
            ->flip();

        return collect($steps)
            ->filter(fn (array $step): bool => collect($step['audit'])->contains(fn (array $pair): bool => collect($pair[1])->contains(fn (string $action): bool => $found->has("{$pair[0]}|{$action}"))))
            ->keys()
            ->all();
    }

    private function help(User $user, string $slug): ?array
    {
        $row = $slug === '' ? null : $this->library->find($user, $slug);

        return $row === null ? null : ['slug' => $row->slug, 'title' => HelpArticleShape::summary($row, 'kipucontrol')['title']];
    }

    private function closed(User $user): bool
    {
        return DB::table('help_first_steps')
            ->where('user_id', $user->getKey())
            ->where(fn ($query) => $query->whereNotNull('dismissed_at')->orWhereNotNull('completed_at'))
            ->exists();
    }

    private function mark(User $user, string $column): void
    {
        DB::statement(
            "insert into help_first_steps (user_id, {$column}) values (?, now())
             on conflict (tenant_id, user_id) do update set {$column} = coalesce(help_first_steps.{$column}, now()), updated_at = now()",
            [$user->getKey()],
        );
    }
}
