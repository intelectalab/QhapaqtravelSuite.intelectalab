<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\HookSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::name('fase3-w.')->controller(HookSubscriptionController::class)->group(function (): void {
    Route::get('integrations/connection', 'connection')->name('integrations.connection');

    Route::middleware('permission:admin.api.manage')->group(function (): void {
        Route::get('integrations/hook-subscriptions/samples', 'samples')->name('integrations.hook-subscriptions.samples');
        Route::post('integrations/hook-subscriptions', 'store')->name('integrations.hook-subscriptions.store');
        Route::delete('integrations/hook-subscriptions/{code}', 'destroy')->name('integrations.hook-subscriptions.destroy');
    });

    Route::get('crm/client-lookup', 'lookup')->middleware('permission:crm.clients.manage|finance.receivables')->name('crm.client-lookup');
});
