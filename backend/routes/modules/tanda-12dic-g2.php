<?php

declare(strict_types=1);

use App\Domain\Channels\Http\Controllers\CmsBlogExtrasController;
use App\Domain\Portal\Http\Controllers\PortalLocaleController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:channels.cms.publish')->prefix('cms')->name('tanda-12dic-g2.cms.')->controller(CmsBlogExtrasController::class)->group(function (): void {
    Route::get('categories', 'categories')->name('categories.index');
    Route::post('categories', 'storeCategory')->name('categories.store');
    Route::patch('categories/{id}', 'updateCategory')->whereUuid('id')->name('categories.update');
    Route::delete('categories/{id}', 'archiveCategory')->whereUuid('id')->name('categories.destroy');
    Route::post('categories/{id}/restore', 'restoreCategory')->whereUuid('id')->name('categories.restore');
    Route::get('contents/{code}/translations', 'translations')->name('translations.index');
    Route::put('contents/{code}/translations/{locale}', 'saveTranslation')->where('locale', '[a-z]{2}')->name('translations.update');
    Route::delete('contents/{code}/translations/{locale}', 'deleteTranslation')->where('locale', '[a-z]{2}')->name('translations.destroy');
});

Route::prefix('portal/client')->name('portal.tanda-12dic-g2.')->controller(PortalLocaleController::class)->group(function (): void {
    Route::get('locale', 'show')->name('locale.show');
    Route::put('locale', 'update')->middleware('throttle:20,1')->name('locale.update');
});
