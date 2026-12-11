<?php

declare(strict_types=1);

use App\Domain\Inbox\Http\Controllers\TeamWhatsappTemplateController;
use Illuminate\Support\Facades\Route;

Route::name('tanda11dic.f.')->group(function (): void {
    Route::post('inbox/whatsapp-templates/team', TeamWhatsappTemplateController::class)->middleware('permission:inbox.whatsapp.manage')->name('whatsapp-templates.team');
});
