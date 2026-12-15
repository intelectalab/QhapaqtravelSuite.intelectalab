<?php

declare(strict_types=1);

use App\Domain\B2bPortal\Http\Controllers\B2bWhiteLabelController;
use App\Domain\Booking\Http\Controllers\ScheduleController;
use App\Domain\Operations\Http\Controllers\CashAdvanceController;
use App\Domain\Operations\Http\Controllers\GuideSpecialtyController;
use App\Domain\Operations\Http\Controllers\RoomingExportController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:operations.view')->prefix('ops')->name('fase4-o.')->group(function (): void {
    Route::get('guide-specialties', [GuideSpecialtyController::class, 'index'])->name('guide-specialties.index');
    Route::get('rooming-lists/{id}/export', [RoomingExportController::class, 'list'])->name('rooming.export');
    Route::get('rooming-export', [RoomingExportController::class, 'date'])->name('rooming.export-date');

    Route::middleware('permission:operations.assign')->group(function (): void {
        Route::post('guide-specialties', [GuideSpecialtyController::class, 'store'])->name('guide-specialties.store');
        Route::patch('guide-specialties/{id}', [GuideSpecialtyController::class, 'update'])->name('guide-specialties.update');
        Route::delete('guide-specialties/{id}', [GuideSpecialtyController::class, 'destroy'])->name('guide-specialties.destroy');
    });
});

Route::get('supplier/rooming-lists/{id}/export', [RoomingExportController::class, 'supplier'])->middleware('permission:supplier.portal.view')->name('fase4-o.supplier.rooming.export');

Route::name('fase4-o.')->controller(ScheduleController::class)->group(function (): void {
    Route::get('reservations/{code}/schedule', 'reservation')->middleware('permission:reservations.view')->name('reservations.schedule');
    Route::put('reservations/{code}/flight-times', 'reservationTimes')->middleware('permission:reservations.modify')->name('reservations.flight-times');
    Route::post('reservations/{code}/schedule/ack', 'reservationAck')->middleware('permission:reservations.modify')->name('reservations.schedule.ack');
    Route::post('quotes/{code}/schedule/ack', 'quoteAck')->middleware('permission:quotes.create')->name('quotes.schedule.ack');
});

Route::middleware('permission:operations.view|finance.treasury')->prefix('ops')->name('fase4-o.')->group(function (): void {
    Route::get('cash-advances', [CashAdvanceController::class, 'index'])->name('cash-advances.index');
    Route::get('cash-advances/options', [CashAdvanceController::class, 'options'])->name('cash-advances.options');
    Route::get('cash-advances/{id}', [CashAdvanceController::class, 'show'])->name('cash-advances.show');
    Route::middleware('permission:operations.assign|finance.treasury')->group(function (): void {
        Route::patch('cash-advances/{id}', [CashAdvanceController::class, 'update'])->name('cash-advances.update');
        Route::post('cash-advances/{id}/expenses', [CashAdvanceController::class, 'storeExpense'])->name('cash-advances.expenses.store');
        Route::delete('cash-advance-expenses/{expense}', [CashAdvanceController::class, 'destroyExpense'])->name('cash-advances.expenses.destroy');
    });
    Route::middleware('permission:finance.treasury')->group(function (): void {
        Route::post('cash-advances', [CashAdvanceController::class, 'store'])->name('cash-advances.store');
        Route::post('cash-advances/{id}/settle', [CashAdvanceController::class, 'settle'])->name('cash-advances.settle');
        Route::post('cash-advances/{id}/void', [CashAdvanceController::class, 'void'])->name('cash-advances.void');
    });
});

Route::prefix('b2b')->name('fase4-o.b2b.')->controller(B2bWhiteLabelController::class)->group(function (): void {
    Route::get('brand', 'show')->name('brand.show');
    Route::post('brand', 'update')->middleware('permission:reservations.create')->name('brand.update');
    Route::get('white-label/vouchers/{code}/pdf', 'voucher')->name('white-label.voucher');
    Route::get('white-label/reservations/{code}/itinerary.pdf', 'itinerary')->middleware('permission:reservations.view')->name('white-label.itinerary');
});
