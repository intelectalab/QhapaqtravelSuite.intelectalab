<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\SupportSessionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['platform.user:verified,admin.tenant.manage', 'throttle:20,1'])->group(function (): void {
    Route::post('tenants/{id}/support-session', [SupportSessionController::class, 'store'])->name('tenants.support-session.store');
});
