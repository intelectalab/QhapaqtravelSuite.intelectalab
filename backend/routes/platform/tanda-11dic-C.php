<?php

declare(strict_types=1);

use App\Domain\Landing\Http\Controllers\BlogExtrasController;
use App\Domain\Landing\Http\Controllers\CrawlerPolicyController;
use App\Domain\Landing\Http\Controllers\GoogleSignupController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->name('tanda-11dic-c.')->group(function (): void {
    Route::get('landing/crawlers', [CrawlerPolicyController::class, 'show'])->name('landing.crawlers.show');
    Route::put('landing/crawlers', [CrawlerPolicyController::class, 'update'])->name('landing.crawlers.update');
    Route::get('integrations/google-signup', [GoogleSignupController::class, 'settings'])->name('integrations.google-signup.show');
    Route::put('integrations/google-signup', [GoogleSignupController::class, 'update'])->name('integrations.google-signup.update');
});

Route::middleware('platform.user:verified,platform.blog.manage')->prefix('blog/{site}/posts/{id}')->where(['site' => 'kipucontrol|rutas-libres', 'id' => '[0-9a-fA-F-]{36}'])->name('tanda-11dic-c.blog.')->controller(BlogExtrasController::class)->group(function (): void {
    Route::post('preview', 'preview')->middleware('throttle:30,1')->name('preview');
    Route::get('translations', 'translations')->name('translations.index');
    Route::put('translations/{locale}', 'saveTranslation')->where('locale', '[a-z]{2}')->name('translations.update');
    Route::delete('translations/{locale}', 'deleteTranslation')->where('locale', '[a-z]{2}')->name('translations.destroy');
});
