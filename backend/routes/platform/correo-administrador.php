<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\TenantAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->group(function (): void {
    Route::post('tenants/{id}/admins/{code}/change-email', [TenantAdminController::class, 'changeEmail'])->name('tenants.admins.change-email');
});
