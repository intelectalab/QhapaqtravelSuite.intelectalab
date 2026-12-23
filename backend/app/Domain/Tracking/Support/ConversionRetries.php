<?php

declare(strict_types=1);

namespace App\Domain\Tracking\Support;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Tracking\Actions\ConversionWorkflow;

final class ConversionRetries
{
    public const EVERY_MINUTES = 15;

    public const RETENTION_DAYS = 90;

    public const NOTICE_AT = 3;

    private const PENDING_DAYS = 7;

    private const BATCH = 200;

    public function __construct(private readonly ConversionWorkflow $conversions) {}

    public function run(TagScope $scope): array
    {
        $count = ['sent' => 0, 'failed' => 0, 'alerts' => 0, 'purged' => $this->purge($scope)];

        if (IntegrationReadiness::unavailable('tracking') !== null) {
            return $count;
        }

        foreach ($this->due($scope) as $row) {
            $status = $this->conversions->redeliver($scope, (int) $row->id);

            if ($status === null) {
                continue;
            }

            $status === 'enviado' ? $count['sent']++ : $count['failed']++;
            $count['alerts'] += $status === 'fallido' && (int) $row->attempts + 1 === self::NOTICE_AT ? 1 : 0;
        }

        return $count;
    }

    private function due(TagScope $scope): iterable
    {
        $minutes = self::EVERY_MINUTES;

        return $scope->db()->table($scope->dispatches.' as d')->join($scope->mappings.' as m', 'm.id', '=', 'd.mapping_id')->join($scope->tags.' as t', 't.id', '=', 'm.tag_id')
            ->where('d.channel', 'servidor')->where('m.active', true)->where('t.status', 'activo')->whereNull('t.deleted_at')
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('d.status', 'fallido')->where('d.attempts', '<', ConversionWorkflow::MAX_ATTEMPTS)
                    ->whereRaw("d.occurred_at + make_interval(mins => {$minutes} * ((2 ^ d.attempts)::int - 1)) <= ?", [now()]))
                ->orWhere(fn ($q) => $q->where('d.status', 'pendiente')->whereBetween('d.occurred_at', [now()->subDays(self::PENDING_DAYS), now()->subMinutes($minutes)])))
            ->orderBy('d.occurred_at')->limit(self::BATCH)->get(['d.id', 'd.attempts']);
    }

    private function purge(TagScope $scope): int
    {
        return $scope->db()->table($scope->dispatches)->where('occurred_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
    }
}
