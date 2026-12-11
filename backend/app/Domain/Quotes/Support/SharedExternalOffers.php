<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Support;

use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Quotes\Actions\ExternalOffers;
use App\Domain\Shared\Money\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SharedExternalOffers
{
    public const SWITCH = 'quote_offers_in_documents';

    public function __construct(private readonly OperationsSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->enabled(self::SWITCH);
    }

    public function forQuote(string $quoteId): array
    {
        if (! $this->enabled()) {
            return [];
        }

        return DB::table('quote_external_offers')->where('quote_id', $quoteId)
            ->where(fn ($query) => $query->where('status', 'emitida')->orWhere(fn ($live) => $live->whereIn('status', ['cotizada', 'retenida'])->where(fn ($date) => $date->whereNull('offer_expires_at')->orWhere('offer_expires_at', '>=', now()))))
            ->orderBy('created_at')->get(['kind', 'summary', 'sell_amount', 'currency', 'offer_expires_at', 'status'])
            ->map(fn (object $row): array => [
                'kind' => (string) $row->kind,
                'kind_label' => ExternalOffers::KINDS[$row->kind] ?? (string) $row->kind,
                'summary' => (string) $row->summary,
                'amount' => Decimal::toApi((string) $row->sell_amount),
                'currency' => (string) $row->currency,
                'expires_at' => $row->status === 'emitida' || $row->offer_expires_at === null ? null : Carbon::parse((string) $row->offer_expires_at)->toIso8601String(),
                'issued' => $row->status === 'emitida',
            ])->values()->all();
    }
}
