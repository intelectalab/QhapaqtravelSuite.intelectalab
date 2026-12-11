<?php

declare(strict_types=1);

use App\Domain\Landing\Http\Controllers\LandingNoticeSettingsController;
use App\Domain\Showcase\Http\Controllers\ShowcaseBillingController;
use Illuminate\Support\Facades\Route;

Route::name('tanda12dic.g1.')->group(function (): void {
    Route::middleware('platform.user:verified,platform.blog.manage')->controller(LandingNoticeSettingsController::class)->group(function (): void {
        Route::get('landing/comment-notice', 'comments')->name('comment-notice.show');
        Route::put('landing/comment-notice', 'updateComments')->name('comment-notice.update');
    });

    Route::middleware('platform.user:verified,admin.tenant.manage')->group(function (): void {
        Route::get('landing/newsletter-settings', [LandingNoticeSettingsController::class, 'newsletter'])->name('newsletter-settings.show');
        Route::put('landing/newsletter-settings', [LandingNoticeSettingsController::class, 'updateNewsletter'])->name('newsletter-settings.update');
        Route::get('showcase/billing-policy', [ShowcaseBillingController::class, 'show'])->name('showcase-billing.show');
        Route::put('showcase/billing-policy', [ShowcaseBillingController::class, 'update'])->name('showcase-billing.update');
    });
});
