<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\HandlesPaymentCallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\SubmitPaymentReferenceRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Storefront payments: the methods on offer, guests reporting a transfer reference for their
 * order, and gateway callbacks (webhooks).
 */
class ShopPaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function methods(): JsonResponse
    {
        return response()->json(['data' => $this->payments->availableMethods()->map(fn (PaymentMethod $method): array => [
            'key' => $method->code,
            'label' => $method->name,
            'description' => $method->description,
            'min_order_amount' => $method->min_order_amount,
            'max_order_amount' => $method->max_order_amount,
            'customer_reference' => $method->customer_reference,
        ])->values()]);
    }

    /**
     * Guest orders: the order number plus ?key= (the access key from checkout).
     */
    public function submitReference(SubmitPaymentReferenceRequest $request, string $orderNumber): OrderResource
    {
        $order = Order::query()->where('order_number', $orderNumber)->whereNull('user_id')->first();

        abort_unless($order?->acceptsAccessKey($request->query('key')) ?? false, 404);

        $this->payments->submitReference($order, $request->string('transaction_id')->toString(), $request->input('note'));

        return new OrderResource($order->refresh()->load(['items', 'statusHistory', 'payments', 'shipments.courier', 'shipments.events']));
    }

    /**
     * A gateway reports a payment result. 404 for gateways that do not use callbacks.
     */
    public function callback(Request $request, PaymentGatewayManager $gateways, string $method): JsonResponse
    {
        $paymentMethod = PaymentMethod::query()->where('code', $method)->firstOrFail();
        $gateway = $gateways->for($paymentMethod);

        abort_unless($gateway instanceof HandlesPaymentCallbacks, Response::HTTP_NOT_FOUND);

        try {
            $callback = $gateway->parseCallback($request, $paymentMethod);
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $this->payments->applyCallback($paymentMethod, $callback);

        return response()->json(['message' => 'OK']);
    }
}
