<?php

declare(strict_types=1);

use App\Domain\Catalog\Http\Controllers\ProductExtrasController;
use Illuminate\Support\Facades\Route;

Route::controller(ProductExtrasController::class)->middleware('permission:catalog.products.update')->group(function (): void {
    Route::post('catalog/products/{id}/media/reorder', 'reorderMedia')->name('tanda-b.catalog.products.media.reorder');
    Route::patch('catalog/products/{id}/related/{relId}', 'updateRelated')->name('tanda-b.catalog.products.related.update');
    Route::patch('catalog/products/{id}/config-groups/{groupId}', 'updateConfigGroup')->name('tanda-b.catalog.products.config-groups.update');
});
