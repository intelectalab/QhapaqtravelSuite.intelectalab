<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\BroadcastAuthController;
use Illuminate\Support\Facades\Route;

Route::post('broadcasting/auth', BroadcastAuthController::class)->middleware('throttle:60,1')->name('broadcasting.auth');
Route::get('me/realtime', [BroadcastAuthController::class, 'config'])->name('me.realtime');
