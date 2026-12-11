<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Http\Controllers;

use App\Domain\Growth\Shared\GrowthRules;
use App\Domain\Growth\Whatsapp\WhatsappTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TeamWhatsappTemplateController
{
    public function __invoke(Request $request, WhatsappTemplates $templates): JsonResponse
    {
        return response()->json(['data' => $templates->addTeamTemplates(GrowthRules::actor($request))], 201);
    }
}
