<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use App\Services\CouponService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Coupons. Route permissions: coupons.{view,create,update,delete}.
 */
class CouponController extends Controller
{
    public function __construct(private readonly CouponService $coupons) {}

    /**
     * Filters: search, type, state (active|scheduled|expired|inactive). Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CouponResource::collection(
            Coupon::query()
                ->filter($request->only(['search', 'type', 'state']))
                ->withSum('usages', 'discount')
                ->latest('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    public function store(SaveCouponRequest $request): JsonResponse
    {
        return $this->show($this->coupons->save($request->validated()))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Coupon $coupon): CouponResource
    {
        return new CouponResource($coupon->load(['products:id,name,slug,sku,featured_image_path', 'categories:id,name'])->loadSum('usages', 'discount'));
    }

    public function update(SaveCouponRequest $request, Coupon $coupon): CouponResource
    {
        return $this->show($this->coupons->save($request->validated(), $coupon));
    }

    public function destroy(Coupon $coupon): Response
    {
        $coupon->delete();

        return response()->noContent();
    }
}
