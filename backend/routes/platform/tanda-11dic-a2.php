<?php

declare(strict_types=1);

use App\Domain\Site\Http\Controllers\SiteDefaultsController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(SiteDefaultsController::class)->name('tanda-11dic-a2.')->group(function (): void {
    Route::get('settings/site-defaults', 'show')->name('settings.site-defaults.show');
    Route::put('settings/site-defaults', 'update')->name('settings.site-defaults.update');
});
