<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateReviewsRequest;
use App\Http\Resources\ProductReviewResource;
use App\Models\Admin;
use App\Models\ProductReview;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Product review moderation. Route permissions: reviews.view, reviews.update (approve, reject,
 * reply), reviews.delete.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    /**
     * Filters: search, status, rating, verified (1|0), replied (1|0), product_id. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ProductReviewResource::collection(
            ProductReview::query()
                ->with(['product:id,name,slug,deleted_at', 'order:id,order_number', 'replyAdmin:id,name'])
                ->filter($request->only(ProductReview::FILTERS))
                ->latest('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    /**
     * Body: reply (empty removes it).
     */
    public function reply(Request $request, ProductReview $review): ProductReviewResource
    {
        $request->validate(['reply' => ['nullable', 'string', 'max:2000']]);

        return new ProductReviewResource($this->reviews->reply($review, $request->input('reply'), $this->admin($request))->load('replyAdmin:id,name'));
    }

    /**
     * Body: action (approve|reject|delete), ids. Deleting also needs reviews.delete.
     */
    public function bulk(ModerateReviewsRequest $request): JsonResponse
    {
        $ids = array_map('intval', $request->validated('ids'));
        $action = $request->validated('action');

        abort_if($action === 'delete' && ! $this->admin($request)->can('reviews.delete'), Response::HTTP_FORBIDDEN);

        $count = match ($action) {
            'approve' => $this->reviews->moderate($ids, ReviewStatus::Approved, $this->admin($request)),
            'reject' => $this->reviews->moderate($ids, ReviewStatus::Rejected, $this->admin($request)),
            default => $this->reviews->delete($ids),
        };

        return response()->json(['affected' => $count]);
    }

    public function destroy(ProductReview $review): Response
    {
        $this->reviews->delete([$review->id]);

        return response()->noContent();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
