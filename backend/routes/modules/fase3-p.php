<?php

declare(strict_types=1);

use App\Domain\Channels\Http\Controllers\WordPressPluginController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:channels.ecommerce.manage|admin.api.manage')->group(function (): void {
    Route::get('channels/widget/wordpress/plugin', [WordPressPluginController::class, 'download'])->name('channels.web.wordpress.download');

    Route::middleware('permission:channels.ecommerce.manage')->group(function (): void {
        Route::post('channels/widget/wordpress/key', [WordPressPluginController::class, 'storeKey'])->name('channels.web.wordpress.key.store');
        Route::delete('channels/widget/wordpress/key', [WordPressPluginController::class, 'destroyKey'])->name('channels.web.wordpress.key.destroy');
    });
});
