<?php

declare(strict_types=1);

namespace App\Domain\Site\Http\Controllers;

use App\Domain\Site\Support\SiteContent;
use Illuminate\Http\JsonResponse;

final class SiteBlogController
{
    public function categories(SiteContent $content): JsonResponse
    {
        return response()->json(['data' => $content->categories()]);
    }
}
