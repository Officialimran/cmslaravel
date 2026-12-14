<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSiteOptionsRequest;
use App\Services\SiteOptionService;
use Illuminate\Http\JsonResponse;

/**
 * Global website settings. Route permissions: settings.view (show), settings.update (update).
 */
class SiteOptionController extends Controller
{
    public function __construct(private readonly SiteOptionService $siteOptions) {}

    /**
     * Every option as stored, including inactive social links and their ids.
     */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->siteOptions->forAdmin()]);
    }

    /**
     * Partial update: only the options sent change. Send multipart (POST + `_method=PUT`) to upload images.
     */
    public function update(SaveSiteOptionsRequest $request): JsonResponse
    {
        $this->siteOptions->update($request->validated());

        return $this->show();
    }
}
