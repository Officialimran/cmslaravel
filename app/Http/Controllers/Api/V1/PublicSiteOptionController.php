<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SiteOptionService;
use Illuminate\Http\JsonResponse;

/**
 * Public, read-only global website settings: logos, footer, active social links, contact details,
 * addresses and map — everything needed to render the site chrome in one request.
 */
class PublicSiteOptionController extends Controller
{
    public function __invoke(SiteOptionService $siteOptions): JsonResponse
    {
        return response()->json(['data' => $siteOptions->forWebsite()]);
    }
}
