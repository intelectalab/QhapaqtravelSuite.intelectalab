<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:admin.settings.manage')->name('admin.')->group(function (): void {
    Route::get('settings/security', [SecurityController::class, 'show'])->name('settings.security.show');
    Route::put('settings/security', [SecurityController::class, 'update'])->name('settings.security.update');
});
