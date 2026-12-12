<?php

declare(strict_types=1);

use App\Domain\Marketing\Http\Controllers\PublicCampaignTrackingController;
use Illuminate\Support\Facades\Route;

Route::controller(PublicCampaignTrackingController::class)->name('tanda-13dic-h3.messages.tracking.')->group(function (): void {
    Route::get('messages/open/{token}', 'messageOpen')->name('open');
    Route::get('messages/click/{token}', 'messageClick')->name('click');
});
