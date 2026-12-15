<?php

declare(strict_types=1);

use App\Domain\Showcase\Http\Controllers\SiteHostController;
use Illuminate\Support\Facades\Route;

Route::get('site-host', SiteHostController::class)->middleware('throttle:600,1')->name('fase3-d.site-host');
