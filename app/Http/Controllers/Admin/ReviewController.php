<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateReviewsRequest;
use App\Http\Resources\ProductReviewResource;
use App\Models\Admin;
use App\Models\ProductReview;
use App\Services\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product review moderation. Route permissions: reviews.view, reviews.update (approve, reject,
 * reply), reviews.delete.
 */
class ReviewController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly ReviewService $reviews) {}

    /**
     * Filters: see ProductReview::FILTERS.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(ProductReview::FILTERS);

        return Inertia::render('Reviews/Index', [
            'reviews' => ProductReviewResource::collection(
                ProductReview::query()
                    ->filter($filters)
                    ->with(['product:id,name,slug,deleted_at', 'order:id,order_number', 'replyAdmin:id,name'])
                    ->latest('id')
                    ->paginate($this->perPage($request, 20))
                    ->withQueryString()
            ),
            'filters' => $filters,
            'counts' => ProductReview::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'statuses' => ReviewStatus::options(),
        ]);
    }

    public function reply(Request $request, ProductReview $review): RedirectResponse
    {
        $request->validate(['reply' => ['nullable', 'string', 'max:2000']]);
        $this->reviews->reply($review, $request->input('reply'), $this->admin($request));
        $this->toast($review->reply !== null ? 'Reply saved.' : 'Reply removed.');

        return back();
    }

    /**
     * Approve, reject or delete the selected reviews.
     */
    public function bulk(ModerateReviewsRequest $request): RedirectResponse
    {
        $ids = array_map('intval', $request->validated('ids'));
        $action = $request->validated('action');

        if ($action === 'delete' && ! $this->admin($request)->can('reviews.delete')) {
            abort(403);
        }

        $count = match ($action) {
            'approve' => $this->reviews->moderate($ids, ReviewStatus::Approved, $this->admin($request)),
            'reject' => $this->reviews->moderate($ids, ReviewStatus::Rejected, $this->admin($request)),
            default => $this->reviews->delete($ids),
        };

        $verb = ['approve' => 'approved', 'reject' => 'rejected', 'delete' => 'deleted'][$action];
        $this->toast("{$count} ".str('review')->plural($count)." {$verb}.");

        return back();
    }

    public function destroy(ProductReview $review): RedirectResponse
    {
        $this->reviews->delete([$review->id]);
        $this->toast('Review deleted.');

        return back();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
