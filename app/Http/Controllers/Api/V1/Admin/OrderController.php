<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreInternalNoteRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Admin;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Order management. Route permissions: orders.view, orders.update.
 */
class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    /**
     * Filters: search, status, payment_status, payment_method, user_id, customer (guest|registered),
     * from, to. Sorting: ?sort=-placed_at | grand_total | -grand_total. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->with('customer:id,name,email')
            ->filter($request->only(Order::FILTERS))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(['items', 'customer', 'statusHistory.admin:id,name', 'notes.admin:id,name', 'payments.admin:id,name', 'shipments.courier', 'shipments.events']));
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): OrderResource
    {
        $data = $request->validated();

        $this->orders->changeStatus($order, OrderStatus::from($data['status']), $this->admin($request), $data['note'] ?? null, isset($data['restock']) ? (bool) $data['restock'] : null);

        return $this->show($order->refresh());
    }

    public function storeNote(StoreInternalNoteRequest $request, Order $order): JsonResponse
    {
        $note = $this->orders->addNote($order, $this->admin($request), $request->validated('body'));

        return response()->json(['data' => ['id' => $note->id, 'body' => $note->body, 'created_at' => $note->created_at]], Response::HTTP_CREATED);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
