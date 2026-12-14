<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to active, published services for the website frontend.
 */
class PublicServiceController extends Controller
{
    /**
     * Filters: search, category (slug), category_id, is_featured, is_trending, is_home,
     * published_from, published_to. Sorting: ?sort=-published_at (default). Status is
     * not filterable here: only published services are ever returned.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $services = Service::query()
            ->published()
            ->with($this->relations())
            ->filter($request->only(array_diff(Service::FILTERS, ['status'])))
            ->sorted($request->query('sort'), '-published_at')
            ->paginate($this->perPage($request, 10, 50))
            ->withQueryString();

        return ServiceResource::collection($services);
    }

    public function show(string $slug): ServiceResource
    {
        $service = Service::query()
            ->published()
            ->with($this->relations())
            ->where('slug', $slug)
            ->firstOrFail();

        return new ServiceResource($service);
    }

    /**
     * Relations returned with every service: its widgets, and its categories (inactive
     * categories are not exposed on the website).
     *
     * @return array<int|string, mixed>
     */
    private function relations(): array
    {
        return [
            'categories' => fn (BelongsToMany $query) => $query->active()->select(['service_categories.id', 'name', 'slug']),
            'author:id,name',
            'widgets',
        ];
    }
}
