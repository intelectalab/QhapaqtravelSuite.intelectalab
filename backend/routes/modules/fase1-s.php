<?php

declare(strict_types=1);

use App\Domain\Operations\Http\Controllers\SharedDepartureController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:operations.view')->prefix('ops')->group(function (): void {
    Route::get('shared-departures', [SharedDepartureController::class, 'index'])->name('ops.shared-departures.index');
    Route::get('shared-departures/{code}', [SharedDepartureController::class, 'show'])->name('ops.shared-departures.show');

    Route::middleware('permission:operations.assign')->group(function (): void {
        Route::patch('shared-departures/{code}', [SharedDepartureController::class, 'update'])->name('ops.shared-departures.update');
        Route::post('shared-departures/{code}/validate', [SharedDepartureController::class, 'preview'])->name('ops.shared-departures.validate');
        Route::put('shared-departures/{code}/resources', [SharedDepartureController::class, 'assign'])->name('ops.shared-departures.resources');
        Route::post('shared-departures/{code}/release', [SharedDepartureController::class, 'release'])->name('ops.shared-departures.release');
        Route::post('shared-departures/{code}/confirm', [SharedDepartureController::class, 'confirm'])->name('ops.shared-departures.confirm');
        Route::post('shared-departures/{code}/split', [SharedDepartureController::class, 'split'])->name('ops.shared-departures.split');
        Route::put('assignments/{assignment}/shared-departure', [SharedDepartureController::class, 'move'])->name('ops.assignments.shared-departure');
    });
});
