<?php

declare(strict_types=1);

use App\Domain\Growth\Http\Controllers\PlatformMarketplaceController;
use Illuminate\Support\Facades\Route;

Route::name('tanda13dic.h4.')->middleware('platform.user:verified,admin.tenant.manage')->controller(PlatformMarketplaceController::class)->group(function (): void {
    Route::get('marketplace/settlements', 'settlements')->name('marketplace.settlements.index');
    Route::get('marketplace/settings', 'settings')->name('marketplace.settings.show');
    Route::put('marketplace/settings', 'update')->name('marketplace.settings.update');
});
