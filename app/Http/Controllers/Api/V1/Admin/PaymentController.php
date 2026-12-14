<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmPaymentRequest;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Payment transactions. Route permissions: payments.view, payments.create (record, confirm,
 * reject), payments.refund.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Filters: search, type (payment|refund), status, payment_method_id, from, to. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PaymentResource::collection(
            Payment::query()
                ->with(['order:id,order_number,customer_name,grand_total', 'admin:id,name'])
                ->filter($request->only(Payment::FILTERS))
                ->latest('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    public function store(RecordPaymentRequest $request, Order $order): JsonResponse
    {
        $payment = $this->payments->record($order, $request->validated(), $this->admin($request));

        return (new PaymentResource($payment))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function refund(RecordPaymentRequest $request, Order $order): JsonResponse
    {
        $refund = $this->payments->refund($order, $request->safe()->except('payment_method_id'), $this->admin($request));

        return (new PaymentResource($refund))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function confirm(ConfirmPaymentRequest $request, Payment $payment): PaymentResource
    {
        return new PaymentResource($this->payments->confirm($payment, $this->admin($request), $request->validated('amount'), $request->validated('note')));
    }

    public function reject(ConfirmPaymentRequest $request, Payment $payment): PaymentResource
    {
        return new PaymentResource($this->payments->reject($payment, $this->admin($request), $request->validated('note')));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
