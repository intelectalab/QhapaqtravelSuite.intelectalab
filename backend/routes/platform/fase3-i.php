<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\TravelInventorySettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(TravelInventorySettingsController::class)->name('fase3-i.')->group(function (): void {
    Route::get('integrations/travel-inventory', 'show')->name('integrations.travel-inventory.show');
    Route::put('integrations/travel-inventory', 'update')->name('integrations.travel-inventory.update');
    Route::post('integrations/travel-inventory/test', 'test')->middleware('throttle:6,1')->name('integrations.travel-inventory.test');
});
