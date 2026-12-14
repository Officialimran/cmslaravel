<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Enums\AuthGuard;
use App\Enums\ReturnReason;
use App\Enums\ReturnType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\CreateReturnRequest;
use App\Http\Resources\ReturnRequestResource;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\ReturnService;
use App\Services\StoreSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The signed-in customer's returns. Route permission (user guard): orders.view.
 */
class ReturnController extends Controller
{
    /**
     * @var list<string>
     */
    private const DETAIL = ['order', 'items.orderItem', 'events', 'creditNote:id,return_request_id,number'];

    public function __construct(private readonly ReturnService $returns) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ReturnRequestResource::collection(
            $this->customer($request)->returnRequests()
                ->with(['order', 'items.orderItem'])
                ->latest('id')
                ->paginate($this->perPage($request, 10, 50))
                ->withQueryString()
        );
    }

    public function show(Request $request, string $returnNumber): ReturnRequestResource
    {
        return new ReturnRequestResource($this->find($request, $returnNumber)->load(self::DETAIL));
    }

    /**
     * What can be returned from an order: whether returns are open for it, the choices and each
     * item's returnable quantity.
     */
    public function options(Request $request, StoreSettingsService $settings, string $orderNumber): JsonResponse
    {
        $order = $this->order($request, $orderNumber);
        $deliveredAt = $this->returns->deliveredAt($order);
        $window = $settings->returnWindowDays();

        return response()->json(['data' => [
            'eligible' => ($issue = $this->returns->customerIssue($order)) === null,
            'message' => $issue,
            'return_by' => $window > 0 && $deliveredAt !== null ? $deliveredAt->copy()->addDays($window)->toDateString() : null,
            'types' => ReturnType::options(),
            'reasons' => ReturnReason::options(),
            'items' => $this->returns->returnableItems($order)->map(fn (array $row): array => [
                'order_item_id' => $row['item']->id,
                'product_name' => $row['item']->product_name,
                'variation_label' => $row['item']->variation_label,
                'image_url' => $row['item']->image_url,
                'quantity' => $row['item']->quantity,
                'returnable' => $row['returnable'],
            ])->values(),
        ]]);
    }

    public function store(CreateReturnRequest $request, string $orderNumber): JsonResponse
    {
        $return = $this->returns->create($this->order($request, $orderNumber), $request->validated(), $this->customer($request));

        return (new ReturnRequestResource($return->load(self::DETAIL)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function cancel(Request $request, string $returnNumber): ReturnRequestResource
    {
        $return = $this->returns->cancel($this->find($request, $returnNumber), null, $this->customer($request), 'Cancelled by the customer.');

        return new ReturnRequestResource($return->load(self::DETAIL));
    }

    private function find(Request $request, string $returnNumber): ReturnRequest
    {
        return $this->customer($request)->returnRequests()->where('return_number', $returnNumber)->firstOrFail();
    }

    private function order(Request $request, string $orderNumber): Order
    {
        return $this->customer($request)->orders()->where('order_number', $orderNumber)->firstOrFail();
    }

    private function customer(Request $request): User
    {
        /** @var User */
        return $request->user(AuthGuard::User->value);
    }
}
