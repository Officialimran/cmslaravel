<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductReviewResource;
use App\Models\Product;
use App\Services\ReviewService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Approved reviews of a product with its rating summary.
 */
class ShopReviewController extends Controller
{
    /**
     * Filters: rating (1–5). Sort: newest (default), highest, lowest. Pagination: page, per_page.
     */
    public function index(Request $request, ReviewService $reviews, string $slug): AnonymousResourceCollection
    {
        $product = Product::query()->active()->where('slug', $slug)->firstOrFail();
        $rating = $request->integer('rating');

        $page = $product->reviews()
            ->approved()
            ->when($rating >= 1 && $rating <= 5, fn ($query) => $query->where('rating', $rating))
            ->when($request->query('sort') === 'highest', fn ($query) => $query->orderByDesc('rating'))
            ->when($request->query('sort') === 'lowest', fn ($query) => $query->orderBy('rating'))
            ->latest('id')
            ->paginate($this->perPage($request, 10, 50))
            ->withQueryString();

        return ProductReviewResource::collection($page)->additional(['summary' => $reviews->summary($product)]);
    }
}
