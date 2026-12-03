<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\ConsoleUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('console-users')->name('console-users.')->controller(ConsoleUserController::class)->middleware('platform.user:verified,admin.tenant.manage')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::patch('{id}', 'update')->name('update');
    Route::post('{id}/deactivate', 'deactivate')->name('deactivate');
    Route::post('{id}/reactivate', 'reactivate')->name('reactivate');
    Route::post('{id}/resend-invitation', 'resend')->name('resend');
    Route::post('{id}/reset-mfa', 'resetMfa')->name('reset-mfa');
});
