<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\PlatformAccessSettingsController;
use App\Domain\Platform\Http\Controllers\PlatformAssistantPacksController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->name('tanda-11dic-d.')->group(function (): void {
    Route::controller(PlatformAccessSettingsController::class)->group(function (): void {
        Route::get('settings/mail-sender', 'sender')->name('settings.mail-sender.show');
        Route::put('settings/mail-sender', 'saveSender')->name('settings.mail-sender.update');
        Route::get('settings/login-lockout', 'lockout')->name('settings.login-lockout.show');
        Route::put('settings/login-lockout', 'saveLockout')->name('settings.login-lockout.update');
    });

    Route::controller(PlatformAssistantPacksController::class)->group(function (): void {
        Route::get('ai/request-packs', 'index')->name('ai.request-packs.index');
        Route::put('ai/request-packs/{plan}', 'update')->whereIn('plan', ['starter', 'professional', 'enterprise'])->name('ai.request-packs.update');
        Route::get('backups/legacy', 'legacy')->name('backups.legacy.index');
    });
});
