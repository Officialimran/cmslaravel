<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentTransactionStatus;
use App\Enums\PaymentTransactionType;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmPaymentRequest;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payment history and payment actions on orders.
 * Route permissions: payments.view (list), payments.create (record, confirm, reject), payments.refund.
 */
class PaymentController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Filters: see Payment::FILTERS.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(Payment::FILTERS);
        $query = Payment::query()->filter($filters);

        $totals = (clone $query)
            ->where('status', PaymentTransactionStatus::Completed)
            ->toBase()
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return Inertia::render('Payments/Index', [
            'payments' => PaymentResource::collection(
                $query->with(['order:id,order_number,customer_name,grand_total', 'admin:id,name'])
                    ->latest('id')
                    ->paginate($this->perPage($request, 20))
                    ->withQueryString()
            ),
            'filters' => $filters,
            'totals' => [
                'received' => number_format((float) ($totals[PaymentTransactionType::Payment->value] ?? 0), 2, '.', ''),
                'refunded' => number_format((float) ($totals[PaymentTransactionType::Refund->value] ?? 0), 2, '.', ''),
                'pending' => Payment::query()->where('status', PaymentTransactionStatus::Pending)->count(),
            ],
            'types' => PaymentTransactionType::options(),
            'statuses' => PaymentTransactionStatus::options(),
            'methods' => collect($this->payments->methodOptions())->map(fn (string $name, int $id): array => ['value' => (string) $id, 'label' => $name])->values(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function store(RecordPaymentRequest $request, Order $order): RedirectResponse
    {
        $this->payments->record($order, $request->validated(), $this->admin($request));
        $this->toast('Payment recorded.');

        return back();
    }

    public function confirm(ConfirmPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->payments->confirm($payment, $this->admin($request), $request->validated('amount'), $request->validated('note'));
        $this->toast('Payment confirmed.');

        return back();
    }

    public function reject(ConfirmPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->payments->reject($payment, $this->admin($request), $request->validated('note'));
        $this->toast('Payment rejected.');

        return back();
    }

    public function refund(RecordPaymentRequest $request, Order $order): RedirectResponse
    {
        $this->payments->refund($order, $request->safe()->except('payment_method_id'), $this->admin($request));
        $this->toast('Refund recorded.');

        return back();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
