<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnType;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreInternalNoteRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Admin;
use App\Models\Courier;
use App\Models\Order;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Order management pages. Route permissions: orders.view (list, details, print) and
 * orders.update (status changes, notes).
 */
class OrderController extends Controller
{
    use FlashesToasts;

    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
    ) {}

    /**
     * Filters: see Order::FILTERS. Sorting: ?sort=-placed_at | grand_total | -grand_total.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(Order::FILTERS);

        $orders = Order::query()
            ->with('customer:id,name,email')
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request, 20))
            ->withQueryString();

        return Inertia::render('Orders/Index', [
            'orders' => OrderResource::collection($orders),
            'filters' => [...$filters, 'sort' => $request->query('sort', '')],
            'statusCounts' => fn (): array => $this->statusCounts($filters),
            'statuses' => OrderStatus::options(),
            'paymentStatuses' => PaymentStatus::options(),
            'paymentMethods' => $this->paymentMethods(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function show(Request $request, Order $order, ReturnService $returns): Response
    {
        $order->load(['items', 'customer', 'statusHistory.admin:id,name', 'notes.admin:id,name', 'payments.admin:id,name', 'shipments.courier', 'shipments.events', 'invoices', 'returnRequests']);

        return Inertia::render('Orders/Show', [
            'order' => (new OrderResource($order))->resolve($request),
            'couriers' => Courier::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn (Courier $courier): array => ['value' => $courier->id, 'label' => $courier->name]),
            'paymentMethods' => collect($this->payments->methodOptions())->map(fn (string $name, int $id): array => ['value' => $id, 'label' => $name])->values(),
            'shipmentStatuses' => ShipmentStatus::options(),
            'returnable' => $returns->returnableItems($order)->map(fn (array $row): array => ['order_item_id' => $row['item']->id, 'returnable' => $row['returnable']])->values(),
            'returnTypes' => ReturnType::options(),
            'returnReasons' => ReturnReason::options(),
            'stockMovements' => StockMovementResource::collection($order->stockMovements()->with('warehouse:id,name,code,deleted_at')->get())->resolve($request),
            'transitions' => array_map(fn (OrderStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'releases_stock' => $status->releasesStock() && $order->stock_released_at === null,
                'restocks_by_default' => $status->restocksByDefault(),
            ], $order->status->transitions()),
        ]);
    }

    public function print(Request $request, Order $order, InvoiceService $invoices): Response
    {
        return Inertia::render('Orders/Print', [
            'order' => (new OrderResource($order->load(['items', 'payments', 'shipments.courier'])))->resolve($request),
            'store' => $invoices->store(),
        ]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();
        $status = OrderStatus::from($data['status']);

        $this->orders->changeStatus($order, $status, $this->admin($request), $data['note'] ?? null, isset($data['restock']) ? (bool) $data['restock'] : null);
        $this->toast("Order marked as {$status->label()}.");

        return back();
    }

    public function storeNote(StoreInternalNoteRequest $request, Order $order): RedirectResponse
    {
        $this->orders->addNote($order, $this->admin($request), $request->validated('body'));
        $this->toast('Note added.');

        return back();
    }

    /**
     * Orders per status for the tabs, within the other active filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    private function statusCounts(array $filters): array
    {
        $counts = Order::query()
            ->filter(array_diff_key($filters, ['status' => true]))
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count)
            ->all();

        return ['all' => array_sum($counts), ...$counts];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function paymentMethods(): array
    {
        return collect(PaymentService::labels())
            ->map(fn (string $label, string $code): array => ['value' => $code, 'label' => $label])
            ->values()
            ->all();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
