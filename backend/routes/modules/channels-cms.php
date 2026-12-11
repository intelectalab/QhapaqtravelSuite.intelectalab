<?php

declare(strict_types=1);

use App\Domain\Channels\Http\Controllers\CmsController;
use App\Domain\Channels\Support\CmsDirectory;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:channels.cms.publish|channels.cms.edit')->group(function (): void {
    Route::get('cms/contents', [CmsController::class, 'index'])->name('channels.cms.index');
    Route::post('cms/contents', [CmsController::class, 'store'])->name('channels.cms.store');
    Route::get('cms/contents/{code}', [CmsController::class, 'show'])->name('channels.cms.show');
    Route::post('cms/contents/{code}/preview', [CmsController::class, 'preview'])->name('channels.cms.preview');
    Route::patch('cms/contents/{code}', [CmsController::class, 'update'])->name('channels.cms.update');
    Route::delete('cms/contents/{code}', [CmsController::class, 'destroy'])->middleware('permission:channels.cms.publish')->name('channels.cms.destroy');
    Route::post('cms/images', [CmsController::class, 'uploadImage'])->middleware('throttle:30,1')->name('channels.cms.images.store');
    Route::get('cms/images/{id}', [CmsController::class, 'image'])->whereUuid('id')->name('channels.cms.images.show');

    foreach (array_keys(CmsDirectory::ACTIONS) as $action) {
        $route = Route::post("cms/contents/{code}/{$action}", [CmsController::class, 'transition'])->defaults('action', $action)->name("channels.cms.{$action}");

        if (! in_array($action, CmsDirectory::EDITOR_ACTIONS, true)) {
            $route->middleware('permission:channels.cms.publish');
        }
    }
});
