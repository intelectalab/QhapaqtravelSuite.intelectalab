<?php

declare(strict_types=1);

namespace App\Domain\Help\Support;

use App\Domain\Booking\Rules\RuleResolver;
use App\Domain\Growth\Assistant\PromptSanitizer;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Contracts\HelpAssistant;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Platform\Support\EffectiveLimits;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\SiteTemplates\Support\AiCredits;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class HelpAssistantDesk
{
    public const RULE = 'R-AI-HELP';

    public const KIND = 'ayuda';

    public const METRIC = 'ai_help_month';

    public const DAILY_DEFAULT = 20;

    public const ARTICLES = 4;

    public const SUPPORT_PATH = '/ayuda';

    private const PER_TERM = 6;

    public function __construct(
        private readonly HelpLibrary $library,
        private readonly HelpAssistant $assistant,
        private readonly RuleResolver $rules,
        private readonly AiCredits $credits,
        private readonly TenantContext $context,
        private readonly PromptSanitizer $sanitizer,
    ) {}

    public function status(User $user): array
    {
        $enabled = $this->enabled();

        if (! $enabled) {
            return ['enabled' => false];
        }

        $daily = $this->dailyLimit();
        $allotment = $this->allotment();

        return [
            'enabled' => true,
            'daily_limit' => $daily,
            'remaining_today' => max(0, $daily - $this->usedToday($user)),
            'balance' => $allotment === null ? null : $this->balance($allotment),
        ];
    }

    public function ask(User $user, string $question, ?string $path): array
    {
        if (! $this->rules->on(self::RULE)) {
            throw ApiException::forbidden('RULE_NOT_IN_PLAN', 'El asistente de ayuda está apagado en tu agencia. La administración lo enciende en Administración › Reglas de reserva, si el plan lo incluye.', [HelpLibrary::MANAGE]);
        }

        IntegrationReadiness::refuse('help_ai');
        $daily = $this->dailyLimit();

        if ($this->usedToday($user) >= $daily) {
            throw new ApiException(429, 'AI_HELP_DAILY_LIMIT', 'AI_HELP_DAILY_LIMIT', "Llegaste a las {$daily} preguntas de hoy al asistente. Mañana tienes otras {$daily}; mientras tanto, busca en el centro de ayuda.", [], ['daily_limit' => $daily, 'support_path' => self::SUPPORT_PATH]);
        }

        $question = mb_substr($this->sanitizer->clean($question), 0, 500);
        $articles = $this->retrieve($user, $question, $path);

        if ($articles === []) {
            app(HelpSignals::class)->zeroSearch($user, $question, 'asistente');

            return $this->result(false, '', [], $user);
        }

        $allotment = $this->allotment();
        $balance = $allotment === null ? null : $this->balance($allotment);

        if ($balance !== null && $balance < 1) {
            throw new ApiException(429, 'AI_CREDITS_EXHAUSTED', 'AI_CREDITS_EXHAUSTED', 'Tu agencia ya usó las preguntas al asistente de ayuda de este mes. Se renuevan el primer día del próximo mes; mientras tanto, busca en el centro de ayuda.', [], ['kind' => self::KIND, 'needed' => 1, 'balance' => $balance, 'support_path' => self::SUPPORT_PATH]);
        }

        $completion = $this->assistant->answer($question, array_values($articles));

        if (! $completion->ok) {
            throw new ApiException(502, 'AI_HELP_FAILED', 'AI_HELP_FAILED', (string) ($completion->error ?? 'El asistente no pudo responder. Inténtalo de nuevo en un momento.'));
        }

        if ($balance !== null) {
            DB::transaction(fn (): int => $this->credits->append(self::KIND, 'consumo', -1, null, null, 'Pregunta al asistente de ayuda', (string) $user->getKey()));
        }

        Cache::put($this->counterKey($user), $this->usedToday($user) + 1, now()->addDay());
        $sources = array_values(array_intersect(array_unique((array) ($completion->output['sources'] ?? [])), array_keys($articles)));
        $answer = trim((string) ($completion->output['answer'] ?? ''));
        $answered = (bool) ($completion->output['answered'] ?? false) && $answer !== '' && $sources !== [];

        if (! $answered) {
            app(HelpSignals::class)->zeroSearch($user, $question, 'asistente');
        }

        return $this->result($answered, $answered ? $answer : '', $answered ? array_map(fn (string $slug): array => $articles[$slug]['cite'], $sources) : [], $user);
    }

    private function retrieve(User $user, string $question, ?string $path): array
    {
        $terms = HelpQuestion::terms($question);
        $scores = [];
        $order = [];

        foreach ([implode(' ', $terms), ...$terms] as $index => $term) {
            if ($term === '') {
                continue;
            }

            foreach ($this->library->search($user, $term, $path, self::PER_TERM) as $position => $hit) {
                $slug = (string) $hit['slug'];
                $scores[$slug] = ($scores[$slug] ?? 0) + ($index === 0 ? count($terms) : 1) + ($hit['here'] ? 1 : 0);
                $order[$slug] ??= count($order) * 100 + $position;
            }
        }

        uksort($scores, fn (string $a, string $b): int => [$scores[$b], $order[$a]] <=> [$scores[$a], $order[$b]]);
        $articles = [];

        foreach (array_slice(array_keys($scores), 0, self::ARTICLES) as $slug) {
            $row = $this->library->find($user, $slug);

            if ($row !== null) {
                $articles[$slug] = $this->article($row);
            }
        }

        return $articles;
    }

    private function article(object $row): array
    {
        $title = ProductName::text((string) $row->title);
        $summary = ProductName::text((string) $row->summary);

        return [
            'slug' => (string) $row->slug,
            'title' => $title,
            'summary' => $summary,
            'steps' => array_map(fn (array $step): array => ['title' => ProductName::text((string) ($step['title'] ?? '')), 'text' => ProductName::text((string) ($step['text'] ?? ''))], HelpArticleShape::decode($row->steps)),
            'faqs' => array_map(fn (array $faq): array => ['question' => ProductName::text((string) ($faq['question'] ?? '')), 'answer' => ProductName::text((string) ($faq['answer'] ?? ''))], HelpArticleShape::decode($row->faqs)),
            'cite' => ['slug' => (string) $row->slug, 'title' => $title, 'summary' => $summary, 'module' => (string) $row->module],
        ];
    }

    private function result(bool $answered, string $answer, array $sources, User $user): array
    {
        $daily = $this->dailyLimit();

        return [
            'answered' => $answered,
            'answer' => $answer,
            'sources' => $sources,
            'message' => $answered ? null : 'Esto no está documentado en la ayuda de tu agencia. Revisa el centro de ayuda o pide a la administración que agregue un artículo.',
            'support_path' => self::SUPPORT_PATH,
            'remaining_today' => max(0, $daily - $this->usedToday($user)),
        ];
    }

    private function enabled(): bool
    {
        return $this->rules->on(self::RULE) && IntegrationReadiness::usable('help_ai');
    }

    private function dailyLimit(): int
    {
        $value = $this->rules->param(self::RULE, 'dailyPerUser');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : self::DAILY_DEFAULT;
    }

    private function usedToday(User $user): int
    {
        return (int) Cache::get($this->counterKey($user), 0);
    }

    private function counterKey(User $user): string
    {
        return 'help-ai:'.$this->context->idOrFail().':'.$user->getKey().':'.Carbon::now($this->context->timezone())->toDateString();
    }

    private function allotment(): ?int
    {
        $tenantId = $this->context->idOrFail();
        $planId = DB::connection('pgsql_platform')->table('tenants')->where('id', $tenantId)->value('plan_id');

        return $planId === null ? 0 : EffectiveLimits::limit($tenantId, (string) $planId, self::METRIC);
    }

    private function balance(int $allotment): int
    {
        $this->credits->grantMonthly();
        if ($allotment > 0 && ! $this->grantedThisMonth()) {
            DB::transaction(function () use ($allotment): void {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', [$this->context->idOrFail().':ai-credits:ayuda-grant']);

                if (! $this->grantedThisMonth()) {
                    $this->credits->append(self::KIND, 'asignacion_plan', $allotment, null, null, 'Incluido en el plan');
                }
            });
        }

        return $this->credits->balance(self::KIND);
    }

    private function grantedThisMonth(): bool
    {
        $start = Carbon::now($this->context->timezone())->startOfMonth()->utc();

        return DB::table('fin_ai_credit_ledger')->where('kind', self::KIND)->where('movement', 'asignacion_plan')->where('occurred_at', '>=', $start)->exists();
    }
}
