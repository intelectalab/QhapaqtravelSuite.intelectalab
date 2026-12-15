<?php

declare(strict_types=1);

use App\Domain\Growth\Http\Controllers\AssistantQuoteController;
use App\Domain\Help\Http\Controllers\HelpAssistantController;
use Illuminate\Support\Facades\Route;

Route::name('fase4-ia.')->group(function (): void {
    Route::middleware(['permission:ai.assistant.use', 'permission:quotes.create'])->controller(AssistantQuoteController::class)->group(function (): void {
        Route::post('ai/requests/{id}/quote/preview', 'preview')->name('ai.requests.quote.preview');
        Route::post('ai/requests/{id}/quote', 'store')->name('ai.requests.quote.store');
    });

    Route::post('help/assistant', [HelpAssistantController::class, 'ask'])->middleware('throttle:30,1')->name('help.assistant.ask');
});
