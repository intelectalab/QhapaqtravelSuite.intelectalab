<?php

declare(strict_types=1);

use App\Domain\Growth\Http\Controllers\OtaPlatformController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(OtaPlatformController::class)->name('fase3-o.integrations.ota.')->group(function (): void {
    Route::get('integrations/ota', 'show')->name('show');
    Route::put('integrations/ota/{ota}', 'update')->where('ota', 'viator|getyourguide|civitatis')->name('update');
    Route::post('integrations/ota/{ota}/test', 'test')->where('ota', 'viator|getyourguide|civitatis')->middleware('throttle:10,1')->name('test');
});
