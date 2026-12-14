<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CouponType;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use App\Models\ProductCategory;
use App\Services\CouponService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Coupon pages. Route permissions: coupons.{view,create,update,delete}.
 */
class CouponController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly CouponService $coupons) {}

    /**
     * Filters: search, type, state (active|scheduled|expired|inactive).
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'type', 'state']);

        return Inertia::render('Coupons/Index', [
            'coupons' => CouponResource::collection(
                Coupon::query()
                    ->filter($filters)
                    ->withSum('usages', 'discount')
                    ->latest('id')
                    ->paginate($this->perPage($request, 20))
                    ->withQueryString()
            ),
            'filters' => $filters,
            'types' => CouponType::options(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Coupons/Form', [...$this->formOptions(), 'coupon' => null]);
    }

    public function store(SaveCouponRequest $request): RedirectResponse
    {
        $coupon = $this->coupons->save($request->validated());
        $this->toast("Coupon {$coupon->code} created.");

        return to_route('admin.coupons.index');
    }

    public function edit(Request $request, Coupon $coupon): Response
    {
        $coupon->load(['products:id,name,slug,sku,featured_image_path', 'categories:id,name'])->loadSum('usages', 'discount');

        return Inertia::render('Coupons/Form', [...$this->formOptions(), 'coupon' => (new CouponResource($coupon))->resolve($request)]);
    }

    public function update(SaveCouponRequest $request, Coupon $coupon): RedirectResponse
    {
        $this->coupons->save($request->validated(), $coupon);
        $this->toast("Coupon {$coupon->code} updated.");

        return to_route('admin.coupons.index');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();
        $this->toast("Coupon {$coupon->code} deleted.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'types' => CouponType::options(),
            'categories' => collect(ProductCategory::treeOptions())->map(fn (array $category): array => [
                'value' => $category['id'],
                'label' => str_repeat('— ', $category['depth']).$category['name'],
            ])->values(),
            'currency' => config('ecommerce.currency'),
        ];
    }
}
