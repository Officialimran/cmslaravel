<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTaxClassRequest;
use App\Http\Requests\Admin\SaveTaxRateRequest;
use App\Models\TaxClass;
use App\Models\TaxRate;
use App\Services\TaxService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Tax classes, tax rates and the tax report. Route permissions: tax.view, tax.update.
 */
class TaxController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly TaxService $tax) {}

    public function index(): Response
    {
        return Inertia::render('Tax/Index', [
            'classes' => $this->tax->classes(),
            'productCounts' => fn (): array => $this->tax->productCounts(),
        ]);
    }

    /**
     * Tax collected on orders placed between ?from= and ?to= (default: this month).
     */
    public function report(Request $request): Response
    {
        $from = $this->date($request->query('from')) ?? now()->startOfMonth();
        $to = $this->date($request->query('to')) ?? now();

        return Inertia::render('Tax/Report', [
            'report' => $this->tax->report($from->copy()->startOfDay(), $to->copy()->endOfDay()),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function storeClass(SaveTaxClassRequest $request): RedirectResponse
    {
        $this->tax->createClass($request->validated());
        $this->toast('Tax class created.');

        return back();
    }

    public function updateClass(SaveTaxClassRequest $request, TaxClass $taxClass): RedirectResponse
    {
        $this->tax->updateClass($taxClass, $request->validated());
        $this->toast('Tax class updated.');

        return back();
    }

    public function destroyClass(TaxClass $taxClass): RedirectResponse
    {
        $this->tax->deleteClass($taxClass);
        $this->toast('Tax class deleted.');

        return back();
    }

    public function storeRate(SaveTaxRateRequest $request): RedirectResponse
    {
        $this->tax->saveRate($request->validated());
        $this->toast('Tax rate added.');

        return back();
    }

    public function updateRate(SaveTaxRateRequest $request, TaxRate $taxRate): RedirectResponse
    {
        $this->tax->saveRate($request->validated(), $taxRate);
        $this->toast('Tax rate updated.');

        return back();
    }

    public function destroyRate(TaxRate $taxRate): RedirectResponse
    {
        $taxRate->delete();
        $this->toast('Tax rate deleted.');

        return back();
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
