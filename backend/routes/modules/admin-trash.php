<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\TrashController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:admin.backups.manage')->name('admin.trash.')->group(function (): void {
    Route::get('admin/trash', [TrashController::class, 'index'])->name('index');
    Route::post('admin/trash/{table}/{id}/restore', [TrashController::class, 'restore'])->middleware('idempotent')->name('restore');
});
