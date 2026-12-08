<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\PlatformBackupController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(PlatformBackupController::class)->name('respaldos.')->group(function (): void {
    Route::get('backups', 'index')->name('backups.index');
    Route::post('backups/run', 'run')->middleware(['idempotent', 'throttle:6,1'])->name('backups.run');
    Route::get('backups/extractions', 'extractions')->name('backups.extractions.index');
    Route::get('backups/extractions/{id}/download', 'downloadExtraction')->whereUuid('id')->name('backups.extractions.download');
    Route::get('backups/restore-tests', 'restoreTests')->name('backups.restore-tests.index');
    Route::post('backups/restore-tests', 'startRestoreTest')->middleware(['idempotent', 'throttle:6,1'])->name('backups.restore-tests.store');
    Route::post('backups/{id}/extract', 'extract')->whereUuid('id')->middleware(['idempotent', 'throttle:6,1'])->name('backups.extract');
    Route::get('backups/{id}/download', 'downloadCopy')->whereUuid('id')->name('backups.download');
    Route::get('backups/destination', 'destination')->name('backups.destination.show');
    Route::put('backups/destination', 'updateDestination')->name('backups.destination.update');
    Route::post('backups/destination/test', 'testDestination')->middleware('throttle:6,1')->name('backups.destination.test');
    Route::post('backups/keys', 'generateKeys')->middleware('throttle:6,1')->name('backups.keys.store');
    Route::put('backups/retention', 'updateRetention')->name('backups.retention.update');
});
