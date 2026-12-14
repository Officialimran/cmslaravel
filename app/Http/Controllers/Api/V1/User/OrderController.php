<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\SubmitPaymentReferenceRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The signed-in customer's order history. Route permission (user guard): orders.view.
 */
class OrderController extends Controller
{
    /**
     * Relations shown on a single order.
     *
     * @var list<string>
     */
    private const DETAIL = ['items', 'statusHistory', 'payments', 'shipments.courier', 'shipments.events', 'invoices', 'returnRequests'];

    public function __construct(private readonly OrderService $orders) {}

    /**
     * Filters: status. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = $this->customer($request)->orders()
            ->filter($request->only(['status']))
            ->latest('placed_at')
            ->paginate($this->perPage($request, 10, 50))
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function show(Request $request, string $orderNumber): OrderResource
    {
        return new OrderResource($this->find($request, $orderNumber)->load(self::DETAIL));
    }

    public function cancel(Request $request, string $orderNumber): OrderResource
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        $order = $this->orders->cancelByCustomer($this->find($request, $orderNumber), $this->customer($request), $request->input('reason'));

        return new OrderResource($order->load(self::DETAIL));
    }

    /**
     * Report the transaction ID of a bank or mobile transfer made for the order.
     */
    public function submitPayment(SubmitPaymentReferenceRequest $request, PaymentService $payments, string $orderNumber): OrderResource
    {
        $order = $this->find($request, $orderNumber);
        $payments->submitReference($order, $request->string('transaction_id')->toString(), $request->input('note'));

        return new OrderResource($order->refresh()->load(self::DETAIL));
    }

    /**
     * Download one of the order's invoices or credit notes as PDF.
     */
    public function invoice(Request $request, InvoiceService $invoices, string $orderNumber, string $invoiceNumber): Response
    {
        $invoice = $this->find($request, $orderNumber)->invoices()->where('number', $invoiceNumber)->firstOrFail();

        return response($invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->fileName().'"',
        ]);
    }

    private function find(Request $request, string $orderNumber): Order
    {
        return $this->customer($request)->orders()->where('order_number', $orderNumber)->firstOrFail();
    }

    private function customer(Request $request): User
    {
        /** @var User */
        return $request->user(AuthGuard::User->value);
    }
}
