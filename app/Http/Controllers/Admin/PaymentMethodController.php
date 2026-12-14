<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payment methods page (create and edit happen in a dialog). Methods are switched off rather
 * than deleted, because orders refer to them. Route permissions: payment-methods.view, payment-methods.update.
 */
class PaymentMethodController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly PaymentService $payments) {}

    public function index(PaymentGatewayManager $gateways): Response
    {
        return Inertia::render('PaymentMethods/Index', [
            'methods' => PaymentMethod::query()->withCount('payments')->ordered()->get(),
            'gateways' => collect($gateways->options())->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function store(SavePaymentMethodRequest $request): RedirectResponse
    {
        $this->payments->saveMethod($request->validated());
        $this->toast('Payment method added.');

        return back();
    }

    public function update(SavePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $this->payments->saveMethod($request->validated(), $paymentMethod);
        $this->toast('Payment method updated.');

        return back();
    }
}
