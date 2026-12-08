<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\TenantBackupController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:admin.backups.manage')->name('admin.backups.')->group(function (): void {
    Route::get('admin/backups', [TenantBackupController::class, 'index'])->name('index');
    Route::post('admin/backups', [TenantBackupController::class, 'store'])->middleware(['idempotent', 'throttle:exports'])->name('store');
    Route::put('admin/backups/schedule', [TenantBackupController::class, 'schedule'])->name('schedule');
    Route::get('admin/backups/{code}/download', [TenantBackupController::class, 'download'])->name('download');
});
