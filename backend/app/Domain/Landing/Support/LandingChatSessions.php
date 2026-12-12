<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Platform\Support\ProductName;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LandingChatSessions
{
    public const TABLE = 'platform_landing_chat_sessions';

    public static function tokenHash(string $token): string
    {
        return hash('sha256', 'kipu-chat|'.mb_strtolower(trim($token)));
    }

    public function find(string $token): ?object
    {
        return $this->db()->table(self::TABLE)->where('token_hash', self::tokenHash($token))->first();
    }

    public function open(string $token, string $visitorHash, ?string $page): object
    {
        $hash = self::tokenHash($token);
        $this->db()->statement('insert into '.self::TABLE." (code, token_hash, visitor_hash, page) values ('CHAT-' || lpad(nextval('platform_landing_chat_sessions_code_seq')::text, 6, '0'), ?, ?, ?) on conflict (token_hash) do nothing", [$hash, $visitorHash, $page]);

        return $this->db()->table(self::TABLE)->where('token_hash', $hash)->first();
    }

    public function turns(object $session): array
    {
        return array_values(array_filter((array) json_decode((string) $session->messages, true), fn ($turn): bool => is_array($turn) && isset($turn['role'], $turn['text'])));
    }

    public function append(object $session, array $turns, array $usage): void
    {
        $this->db()->update(
            'update '.self::TABLE.' set messages = messages || ?::jsonb, questions = questions + 1, last_intent = ?, tokens_in = tokens_in + ?, tokens_out = tokens_out + ?, cost_usd = cost_usd + ?::numeric, model = coalesce(?, model), last_message_at = now() where id = ?',
            [json_encode($turns, JSON_UNESCAPED_UNICODE) ?: '[]', $usage['intent'] ?? null, (int) ($usage['tokens_in'] ?? 0), (int) ($usage['tokens_out'] ?? 0), (string) ($usage['cost'] ?? '0'), $usage['model'] ?? null, $session->id],
        );
    }

    public function update(object $session, array $values): void
    {
        $this->db()->table(self::TABLE)->where('id', $session->id)->update($values);
    }

    public function byId(string $id): ?object
    {
        return $this->db()->table(self::TABLE)->where('id', $id)->first();
    }

    public function transcript(object $session, int $max = 6000): string
    {
        $lines = array_map(fn (array $turn): string => ($turn['role'] === 'user' ? 'Visitante: ' : ProductName::text('{asistente}: ')).preg_replace('/\s+/', ' ', trim((string) $turn['text'])), $this->turns($session));
        $text = implode("\n", $lines);

        while (mb_strlen($text) > $max && count($lines) > 1) {
            array_shift($lines);
            $text = implode("\n", $lines);
        }

        return mb_substr($text, -$max);
    }

    public function purge(int $days): int
    {
        return $this->db()->table(self::TABLE)->where('last_message_at', '<', now()->subDays($days))->delete();
    }

    public function usage(): array
    {
        $start = Carbon::now('America/Lima')->startOfMonth()->utc();
        $row = $this->db()->table(self::TABLE)->where('created_at', '>=', $start)
            ->selectRaw('count(*) as conversations, coalesce(sum(questions), 0) as questions, count(handoff_requested_at) as handoffs, count(lead_code) as leads, coalesce(sum(tokens_in), 0) as tokens_in, coalesce(sum(tokens_out), 0) as tokens_out, coalesce(sum(cost_usd), 0) as cost_usd')
            ->first();

        return [
            'month' => Carbon::now('America/Lima')->locale('es')->isoFormat('MMMM [de] YYYY'),
            'conversations' => (int) ($row->conversations ?? 0),
            'questions' => (int) ($row->questions ?? 0),
            'handoffs' => (int) ($row->handoffs ?? 0),
            'leads' => (int) ($row->leads ?? 0),
            'tokens_in' => (int) ($row->tokens_in ?? 0),
            'tokens_out' => (int) ($row->tokens_out ?? 0),
            'cost_usd' => number_format((float) ($row->cost_usd ?? 0), 4, '.', ''),
            'stored' => $this->db()->table(self::TABLE)->count(),
        ];
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
