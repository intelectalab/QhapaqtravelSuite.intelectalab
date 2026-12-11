<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\AgencyLockoutController;
use App\Domain\Admin\Http\Controllers\TrashRecordController;
use App\Domain\Crm\Http\Controllers\ClientDataExportController;
use App\Domain\Growth\Http\Controllers\AssistantPackController;
use Illuminate\Support\Facades\Route;

Route::name('tanda-11dic-d.')->group(function (): void {
    Route::middleware('permission:admin.settings.manage')->controller(AgencyLockoutController::class)->group(function (): void {
        Route::get('settings/security/lockout', 'show')->name('settings.security.lockout.show');
        Route::put('settings/security/lockout', 'update')->name('settings.security.lockout.update');
    });

    Route::get('admin/trash/{table}/{id}', TrashRecordController::class)->middleware('permission:admin.backups.manage')->whereUuid('id')->name('admin.trash.show');

    Route::middleware('permission:crm.clients.manage')->controller(ClientDataExportController::class)->group(function (): void {
        Route::get('crm/clients/{code}/data-exports', 'index')->name('crm.clients.data-exports.index');
        Route::post('crm/clients/{code}/data-exports', 'store')->middleware('throttle:10,1')->name('crm.clients.data-exports.store');
        Route::get('crm/data-exports/{id}/download', 'download')->whereUuid('id')->name('crm.data-exports.download');
    });

    Route::post('ai/request-packs/purchase', AssistantPackController::class)->middleware(['permission:admin.billing.manage', 'idempotent', 'throttle:6,1'])->name('ai.request-packs.purchase');
});
