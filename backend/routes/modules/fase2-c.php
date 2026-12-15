<?php

declare(strict_types=1);

use App\Domain\Crm\Http\Controllers\LeadResponseController;
use Illuminate\Support\Facades\Route;

Route::name('fase2-c.')->controller(LeadResponseController::class)->middleware('permission:crm.leads.view')->group(function (): void {
    Route::get('crm/lead-response-times', 'times')->name('crm.lead-response-times.index');
    Route::get('crm/lead-settings', 'settings')->name('crm.lead-settings.show');
    Route::put('crm/lead-settings', 'saveSettings')->middleware('permission:crm.records.reassign')->name('crm.lead-settings.update');
});
