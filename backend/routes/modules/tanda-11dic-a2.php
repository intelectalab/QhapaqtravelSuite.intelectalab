<?php

declare(strict_types=1);

use App\Domain\Site\Http\Controllers\SiteDesignController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:admin.settings.manage')->prefix('admin/site-design')->name('tanda-11dic-a2.')->group(function (): void {
    Route::put('logo-usage', [SiteDesignController::class, 'logoUsage'])->name('logo-usage');
});
