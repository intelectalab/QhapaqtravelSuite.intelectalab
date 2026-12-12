<?php

declare(strict_types=1);

use App\Domain\Growth\Http\Controllers\MarketplaceSettlementController;
use Illuminate\Support\Facades\Route;

Route::name('tanda-13dic-h4.')->middleware('permission:channels.marketplace.manage')->group(function (): void {
    Route::get('marketplace/settlements', [MarketplaceSettlementController::class, 'index'])->name('marketplace.settlements.index');
});
