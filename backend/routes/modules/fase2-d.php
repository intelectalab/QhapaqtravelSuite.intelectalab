<?php

declare(strict_types=1);

use App\Domain\Operations\Http\Controllers\RouteSheetController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:operations.view')->prefix('ops')->group(function (): void {
    Route::get('shared-departures/{code}/route-sheet', [RouteSheetController::class, 'departure'])->name('ops.shared-departures.route-sheet');
    Route::get('assignments/{assignment}/route-sheet', [RouteSheetController::class, 'assignment'])->name('ops.assignments.route-sheet');
    Route::put('assignments/{assignment}/pickup', [RouteSheetController::class, 'pickup'])->middleware('permission:operations.assign')->name('ops.assignments.pickup');
});
