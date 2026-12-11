<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\TrialPurchasesController;
use Illuminate\Support\Facades\Route;

Route::name('tanda11dic.e1.')->group(function (): void {
    Route::patch('trial-purchases', TrialPurchasesController::class)->name('trial-purchases.update');
});
