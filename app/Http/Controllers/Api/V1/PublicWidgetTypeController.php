<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Http\JsonResponse;

/**
 * Public, read-only access to the active widget types: each with its common fields
 * (title, subtitle, content, image), custom fields and optional repeatable entries.
 */
class PublicWidgetTypeController extends Controller
{
    public function index(WidgetTypeRegistry $types): JsonResponse
    {
        return response()->json(['data' => $types->active()]);
    }

    public function show(string $key, WidgetTypeRegistry $types): JsonResponse
    {
        $type = $types->find($key);

        abort_if($type === null || ! $type['is_active'], 404);

        return response()->json(['data' => $type]);
    }
}
