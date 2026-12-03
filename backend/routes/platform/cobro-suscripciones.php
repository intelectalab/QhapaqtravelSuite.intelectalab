<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\SubscriptionGatewayController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(SubscriptionGatewayController::class)->group(function (): void {
    Route::get('settings/subscription-gateway', 'show')->name('settings.subscription-gateway.show');
    Route::put('settings/subscription-gateway', 'update')->name('settings.subscription-gateway.update');
    Route::post('settings/subscription-gateway/test', 'test')->middleware('throttle:12,1')->name('settings.subscription-gateway.test');
});
