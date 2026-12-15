<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Help\Support\HelpQuestion;
use App\Domain\Integrations\Contracts\HelpAssistant;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Data\AiCompletion;
use App\Domain\Integrations\Support\IntegrationReadiness;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class FakeHelpAssistant implements HelpAssistant
{
    public const MODEL = 'kipu-simulado-1';

    public function answer(string $question, array $articles): AiCompletion
    {
        IntegrationReadiness::refuse('help_ai');

        $terms = HelpQuestion::terms($question);
        $best = null;

        foreach ($articles as $article) {
            foreach ($this->passages($article) as [$context, $passage]) {
                $score = collect($terms)->filter(fn (string $term): bool => str_contains(HelpQuestion::normalize($context), $term))->count();

                if ($score * 2 > count($terms) && $passage !== '' && ($best === null || $score > $best['score'])) {
                    $best = ['score' => $score, 'text' => $passage, 'slug' => (string) $article['slug']];
                }
            }
        }

        $output = $best === null
            ? ['answered' => false, 'answer' => '', 'sources' => []]
            : ['answered' => true, 'answer' => $best['text'], 'sources' => [$best['slug']]];

        $tokensIn = (int) ceil(mb_strlen($question.json_encode($articles, JSON_UNESCAPED_UNICODE)) / 4);
        $tokensOut = (int) ceil(mb_strlen((string) $output['answer']) / 4) + 8;
        $cost = BigDecimal::of($tokensIn)->multipliedBy('0.000003')->plus(BigDecimal::of($tokensOut)->multipliedBy('0.000015'))->toScale(4, RoundingMode::HALF_UP);

        return new AiCompletion(true, $output, $tokensIn, $tokensOut, (string) $cost, self::MODEL);
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function healthcheck(): AdapterResult
    {
        if (($unavailable = IntegrationReadiness::health('help_ai')) !== null) {
            return $unavailable;
        }

        return AdapterResult::success('ok', null, ['simulated' => true]);
    }

    private function passages(array $article): array
    {
        $title = (string) ($article['title'] ?? '');
        $summary = trim((string) ($article['summary'] ?? ''));

        return [
            ...array_map(fn (array $faq): array => [$faq['question'].' '.$faq['answer'], trim((string) $faq['answer'])], $article['faqs'] ?? []),
            ...array_map(fn (array $step): array => [$title.' '.$step['title'].' '.$step['text'], trim($step['title'].': '.$step['text'])], $article['steps'] ?? []),
            [$title.' '.$summary, $summary],
        ];
    }
}
