<?php

declare(strict_types=1);

use App\Domain\Landing\Http\Controllers\BlogExtrasController;
use App\Domain\Landing\Http\Controllers\CrawlerPolicyController;
use App\Domain\Landing\Http\Controllers\GoogleSignupController;
use Illuminate\Support\Facades\Route;

Route::prefix('landing')->name('tanda-11dic-c.landing.')->group(function (): void {
    Route::get('robots', [CrawlerPolicyController::class, 'robots'])->middleware('throttle:60,1')->name('robots');

    Route::controller(GoogleSignupController::class)->prefix('google')->name('google.')->group(function (): void {
        Route::get('/', 'available')->middleware('throttle:60,1')->name('show');
        Route::post('start', 'start')->middleware('throttle:10,1')->name('start');
        Route::post('callback', 'callback')->middleware('throttle:10,1')->name('callback');
        Route::get('tickets/{ticket}', 'ticket')->middleware('throttle:30,1')->where('ticket', '[A-Za-z0-9]{48}')->name('tickets.show');
    });
});

Route::get('blog-preview/{token}', [BlogExtrasController::class, 'draft'])->middleware('throttle:60,1')->where('token', '[A-Za-z0-9_-]{20,200}\.[A-Za-z0-9_-]{43}')->name('tanda-11dic-c.blog-preview.show');
