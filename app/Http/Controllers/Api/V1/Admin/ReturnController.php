<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Admin\ReturnController as WebReturnController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateReturnRequest;
use App\Http\Requests\Admin\ProcessReturnRequest;
use App\Http\Resources\ReturnRequestResource;
use App\Models\Admin;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\ReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Return requests. Route permissions: returns.view, returns.create (open a return for an order),
 * returns.update (approve, reject, receive, complete, cancel).
 */
class ReturnController extends Controller
{
    public function __construct(private readonly ReturnService $returns) {}

    /**
     * Filters: search, status, reason, type, from, to. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ReturnRequestResource::collection(
            ReturnRequest::query()
                ->with(['order:id,order_number,customer_name,customer_email,status,grand_total,amount_paid,amount_refunded', 'items.orderItem'])
                ->filter($request->only(ReturnRequest::FILTERS))
                ->latest('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    public function show(ReturnRequest $return): ReturnRequestResource
    {
        return $this->detail($return);
    }

    public function store(CreateReturnRequest $request, Order $order): JsonResponse
    {
        $return = $this->returns->create($order, $request->validated(), null, $this->admin($request));

        return $this->detail($return)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function approve(ProcessReturnRequest $request, ReturnRequest $return): ReturnRequestResource
    {
        return $this->detail($this->returns->approve($return, $this->admin($request), $request->validated('note')));
    }

    public function reject(ProcessReturnRequest $request, ReturnRequest $return): ReturnRequestResource
    {
        return $this->detail($this->returns->reject($return, $this->admin($request), $request->validated('note')));
    }

    /**
     * Body: restock (order item id => units to put back in stock), note.
     */
    public function receive(ProcessReturnRequest $request, ReturnRequest $return): ReturnRequestResource
    {
        return $this->detail($this->returns->receive($return, $this->admin($request), array_map('intval', $request->validated('restock') ?? []), $request->validated('note')));
    }

    /**
     * Body: amount (defaults to the returned items' value), transaction_id, note.
     */
    public function complete(ProcessReturnRequest $request, ReturnRequest $return): ReturnRequestResource
    {
        return $this->detail($this->returns->complete($return, $this->admin($request), $request->safe()->only(['amount', 'transaction_id', 'note'])));
    }

    public function cancel(ProcessReturnRequest $request, ReturnRequest $return): ReturnRequestResource
    {
        return $this->detail($this->returns->cancel($return, $this->admin($request), null, $request->validated('note')));
    }

    private function detail(ReturnRequest $return): ReturnRequestResource
    {
        return new ReturnRequestResource($return->load(WebReturnController::DETAIL));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
