<?php

declare(strict_types=1);

use App\Domain\Admin\Http\Controllers\ApiAccessController;
use Illuminate\Support\Facades\Route;

Route::name('tanda11dic.e1.')->group(function (): void {
    Route::patch('integrations/api-keys/{code}', [ApiAccessController::class, 'updateKey'])->middleware('permission:admin.api.manage')->name('api-keys.update');
});
