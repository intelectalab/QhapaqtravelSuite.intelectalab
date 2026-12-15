<?php

declare(strict_types=1);

use App\Domain\Crm\Http\Controllers\Fase4CrmController;
use App\Domain\Marketing\Http\Controllers\AutomationSettingsController;
use Illuminate\Support\Facades\Route;

Route::name('fase4-c.')->group(function (): void {
    Route::controller(Fase4CrmController::class)->middleware('permission:crm.leads.view')->group(function (): void {
        Route::patch('crm/leads/{code}/inline', 'inline')->middleware('permission:crm.leads.manage')->name('crm.leads.inline');
        Route::get('crm/saved-views', 'views')->name('crm.saved-views.index');
        Route::post('crm/saved-views', 'storeView')->name('crm.saved-views.store');
        Route::put('crm/saved-views/default', 'defaultView')->name('crm.saved-views.default');
        Route::patch('crm/saved-views/{id}', 'updateView')->name('crm.saved-views.update');
        Route::delete('crm/saved-views/{id}', 'destroyView')->name('crm.saved-views.destroy');
    });

    Route::controller(AutomationSettingsController::class)->middleware('permission:marketing.campaigns.manage')->group(function (): void {
        Route::get('marketing/automation-settings', 'show')->name('marketing.automation-settings.show');
        Route::put('marketing/automation-settings', 'update')->name('marketing.automation-settings.update');
    });
});
