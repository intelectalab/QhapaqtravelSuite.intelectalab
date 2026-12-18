<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\AgencyIntegrationsController;
use Illuminate\Support\Facades\Route;

Route::name('integraciones.')->controller(AgencyIntegrationsController::class)->group(function (): void {
    Route::get('integrations/readiness', 'readiness')->name('readiness');
    Route::get('settings/outgoing-mail', 'mail')->middleware('permission:admin.settings.manage')->name('mail.show');
    Route::put('settings/outgoing-mail', 'connectMail')->middleware(['permission:admin.settings.manage', 'throttle:10,1'])->name('mail.connect');
    Route::put('settings/outgoing-mail/use', 'chooseMail')->middleware('permission:admin.settings.manage')->name('mail.use');
    Route::delete('settings/outgoing-mail', 'disconnectMail')->middleware('permission:admin.settings.manage')->name('mail.disconnect');
    Route::get('settings/incoming-mail', 'inbox')->middleware('permission:admin.settings.manage')->name('inbox.show');
    Route::put('settings/incoming-mail', 'connectInbox')->middleware(['permission:admin.settings.manage', 'throttle:10,1'])->name('inbox.connect');
    Route::delete('settings/incoming-mail', 'disconnectInbox')->middleware('permission:admin.settings.manage')->name('inbox.disconnect');
    Route::post('settings/incoming-mail/sync', 'syncInbox')->middleware(['permission:admin.settings.manage', 'throttle:12,1'])->name('inbox.sync');
});
