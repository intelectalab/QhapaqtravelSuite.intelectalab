<?php

declare(strict_types=1);

use App\Domain\Catalog\Http\Controllers\ProductRouteStopController;
use Illuminate\Support\Facades\Route;

Route::name('tanda-12dic-g3.')->controller(ProductRouteStopController::class)->middleware('permission:catalog.products.view')->group(function (): void {
    Route::get('catalog/products/{code}/route-stops', 'index')->name('catalog.products.route-stops.index');

    Route::middleware('permission:catalog.products.update')->group(function (): void {
        Route::post('catalog/products/{code}/route-stops', 'store')->name('catalog.products.route-stops.store');
        Route::post('catalog/products/{code}/route-stops/reorder', 'reorder')->name('catalog.products.route-stops.reorder');
        Route::patch('catalog/products/{code}/route-stops/{stop}', 'update')->whereUuid('stop')->name('catalog.products.route-stops.update');
        Route::delete('catalog/products/{code}/route-stops/{stop}', 'destroy')->whereUuid('stop')->name('catalog.products.route-stops.destroy');
    });
});
