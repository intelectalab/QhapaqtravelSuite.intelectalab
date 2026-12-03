<?php

declare(strict_types=1);

use App\Domain\Platform\Http\Controllers\OpenAiSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('platform.user:verified,admin.tenant.manage')->controller(OpenAiSettingsController::class)->name('inteligencia-artificial.')->group(function (): void {
    Route::get('integrations/openai', 'show')->name('integrations.openai.show');
    Route::put('integrations/openai', 'update')->name('integrations.openai.update');
    Route::post('integrations/openai/test', 'test')->middleware('throttle:6,1')->name('integrations.openai.test');
});
