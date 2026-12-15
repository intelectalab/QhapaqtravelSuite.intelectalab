<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\CertificatesController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(CertificatesController::class)->name('fase3-d.')->group(function (): void {
    Route::get('integrations/certificates', 'show')->name('integrations.certificates.show');
    Route::put('integrations/certificates', 'update')->name('integrations.certificates.update');
    Route::post('integrations/certificates/test', 'test')->middleware('throttle:6,1')->name('integrations.certificates.test');
});
