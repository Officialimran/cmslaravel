<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\StoreReviewRequest;
use App\Http\Resources\ProductReviewResource;
use App\Models\Product;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The signed-in customer's product reviews.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ProductReviewResource::collection(
            $this->customer($request)->productReviews()
                ->with('product:id,name,slug,deleted_at')
                ->latest('id')
                ->paginate($this->perPage($request, 10, 50))
                ->withQueryString()
        );
    }

    /**
     * Whether the customer can review the product (and why not).
     */
    public function eligibility(Request $request, string $slug): JsonResponse
    {
        $product = $this->product($slug);
        $issue = $this->reviews->customerIssue($product, $this->customer($request));

        return response()->json(['data' => [
            'can_review' => $issue === null,
            'message' => $issue,
            'verified_purchase' => $this->reviews->purchaseOf($product, $this->customer($request)) !== null,
        ]]);
    }

    public function store(StoreReviewRequest $request, string $slug): JsonResponse
    {
        $review = $this->reviews->create($this->product($slug), $this->customer($request), $request->validated(), $request->ip());

        return (new ProductReviewResource($review->load('product:id,name,slug,deleted_at')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function destroy(Request $request, int $review): Response
    {
        $found = $this->customer($request)->productReviews()->whereKey($review)->firstOrFail();
        $this->reviews->delete([$found->id]);

        return response()->noContent();
    }

    private function product(string $slug): Product
    {
        return Product::query()->active()->where('slug', $slug)->firstOrFail();
    }

    private function customer(Request $request): User
    {
        /** @var User */
        return $request->user(AuthGuard::User->value);
    }
}
