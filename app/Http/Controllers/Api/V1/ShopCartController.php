<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesShopCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\AddCartItemRequest;
use App\Http\Requests\Shop\ApplyCouponRequest;
use App\Http\Requests\Shop\UpdateCartItemRequest;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Storefront cart. Guests send the cart token they received (X-Cart-Token header); signed-in
 * customers send their bearer token, and a guest cart from the same browser is merged into
 * theirs. Every response is the full cart with current prices and stock problems per line.
 */
class ShopCartController extends Controller
{
    use ResolvesShopCustomer;

    public function __construct(private readonly CartService $carts) {}

    /**
     * Estimate shipping and tax with ?country=&state=&city=&shipping_method_id=.
     */
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request, $this->carts->find($this->cartToken($request), $this->shopCustomer($request)));
    }

    public function storeItem(AddCartItemRequest $request): JsonResponse
    {
        $cart = $this->carts->findOrCreate($this->cartToken($request), $this->shopCustomer($request));
        $data = $request->validated();

        $this->carts->add(
            $cart,
            Product::query()->findOrFail($data['product_id']),
            isset($data['product_variation_id']) ? ProductVariation::query()->findOrFail($data['product_variation_id']) : null,
            (int) $data['quantity'],
        );

        return $this->respond($request, $cart, Response::HTTP_CREATED);
    }

    public function updateItem(UpdateCartItemRequest $request, int $item): JsonResponse
    {
        $cart = $this->currentCart($request);
        $this->carts->update($cart, $this->line($cart, $item), $request->integer('quantity'));

        return $this->respond($request, $cart);
    }

    public function destroyItem(Request $request, int $item): JsonResponse
    {
        $cart = $this->currentCart($request);
        $this->carts->remove($cart, $this->line($cart, $item));

        return $this->respond($request, $cart);
    }

    public function clear(Request $request): JsonResponse
    {
        $cart = $this->carts->find($this->cartToken($request), $this->shopCustomer($request));

        if ($cart !== null) {
            $this->carts->clear($cart);
        }

        return $this->respond($request, $cart);
    }

    public function applyCoupon(ApplyCouponRequest $request): JsonResponse
    {
        $cart = $this->currentCart($request);
        $this->carts->applyCoupon($cart, $request->string('coupon_code')->toString(), $this->shopCustomer($request), $request->input('email'));

        return $this->respond($request, $cart);
    }

    public function removeCoupon(Request $request): JsonResponse
    {
        $cart = $this->currentCart($request);
        $this->carts->removeCoupon($cart);

        return $this->respond($request, $cart);
    }

    private function currentCart(Request $request): Cart
    {
        return $this->carts->find($this->cartToken($request), $this->shopCustomer($request)) ?? abort(404, 'Cart not found.');
    }

    private function line(Cart $cart, int $id): CartItem
    {
        return $cart->items()->whereKey($id)->firstOrFail();
    }

    private function respond(Request $request, ?Cart $cart, int $status = Response::HTTP_OK): JsonResponse
    {
        $estimate = $request->validate([
            'country' => ['nullable', 'string', 'size:2'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'shipping_method_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $this->carts->summarize($cart, $estimate, $this->shopCustomer($request))], $status);
    }
}
