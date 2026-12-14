<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserPermission;
use App\Exceptions\ActionNotAllowedException;
use App\Http\Controllers\Concerns\ResolvesShopCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Place an order from the current cart (guest or signed-in customer).
 *
 * Responds 201 with the order (the order confirmation). Guests also receive an access_key to
 * look the order up later. Repeating a request with the same idempotency key returns the same
 * order with 200 instead of creating another. meta.payment says what the customer does next to
 * pay (nothing, follow instructions, or go to the gateway's redirect_url).
 */
class ShopCheckoutController extends Controller
{
    use ResolvesShopCustomer;

    public function __invoke(CheckoutRequest $request, CartService $carts, CheckoutService $checkout): JsonResponse
    {
        $customer = $this->shopCustomer($request);

        if ($customer !== null && ! $customer->hasPermissionTo(UserPermission::OrdersCreate->value, 'user')) {
            throw new ActionNotAllowedException('Your account cannot place orders.');
        }

        $result = $checkout->place($carts->find($this->cartToken($request), $customer), $request->validated(), $customer, [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return (new OrderResource($result['order']))
            ->additional(['meta' => [
                'access_key' => $result['access_key'],
                'created' => $result['created'],
                'payment' => $result['payment']->toArray(),
            ]])
            ->response()
            ->setStatusCode($result['created'] ? Response::HTTP_CREATED : Response::HTTP_OK);
    }
}
