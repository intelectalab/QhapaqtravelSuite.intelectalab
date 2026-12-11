<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\QuotaBrakeController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->name('tanda-11dic-f.')->group(function (): void {
    Route::get('settings/quota-brake', [QuotaBrakeController::class, 'show'])->name('settings.quota-brake.show');
    Route::put('settings/quota-brake', [QuotaBrakeController::class, 'update'])->name('settings.quota-brake.update');
});
