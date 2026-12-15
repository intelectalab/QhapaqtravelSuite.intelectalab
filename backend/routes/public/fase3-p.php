<?php

declare(strict_types=1);

use App\Domain\Channels\Http\Controllers\WordPressPluginController;
use Illuminate\Support\Facades\Route;

Route::name('wordpress.')->controller(WordPressPluginController::class)->group(function (): void {
    Route::post('wordpress/connect', 'connect')->middleware('throttle:30,1')->name('connect');
    Route::post('wordpress/verify', 'verify')->middleware('throttle:10,1')->name('verify');
});
