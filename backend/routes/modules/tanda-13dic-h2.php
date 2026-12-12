<?php

declare(strict_types=1);

use App\Domain\Mobile\Http\Controllers\OfflineScanController;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/operator')->name('mobile.operator.')->middleware(['permission:operations.view', 'permission:operations.checkin'])->group(function (): void {
    Route::get('scan-manifest', [OfflineScanController::class, 'manifest'])->middleware('throttle:30,1')->name('scan-manifest');
});
