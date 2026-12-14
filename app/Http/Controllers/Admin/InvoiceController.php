<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\OrderResource;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\InvoiceService;
use App\Services\StoreSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Invoices and credit notes: list, print view, PDF download, issuing and voiding.
 * Route permissions: invoices.view (list, view, download), invoices.create (issue, void).
 */
class InvoiceController extends Controller
{
    use FlashesToasts;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly StoreSettingsService $settings,
    ) {}

    /**
     * Filters: see Invoice::FILTERS.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(Invoice::FILTERS);
        $query = Invoice::query()->filter($filters);

        $totals = (clone $query)
            ->where('status', '!=', InvoiceStatus::Void)
            ->toBase()
            ->selectRaw('type, COUNT(*) as documents, SUM(grand_total) as total')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        return Inertia::render('Invoices/Index', [
            'invoices' => InvoiceResource::collection(
                $query->with(['order:id,order_number', 'invoice:id,number'])
                    ->latest('issued_at')
                    ->latest('id')
                    ->paginate($this->perPage($request, 20))
                    ->withQueryString()
            ),
            'filters' => $filters,
            'totals' => [
                'invoiced' => number_format((float) ($totals[InvoiceType::Invoice->value]->total ?? 0), 2, '.', ''),
                'invoices' => (int) ($totals[InvoiceType::Invoice->value]->documents ?? 0),
                'credited' => number_format((float) ($totals[InvoiceType::CreditNote->value]->total ?? 0), 2, '.', ''),
                'credit_notes' => (int) ($totals[InvoiceType::CreditNote->value]->documents ?? 0),
            ],
            'types' => InvoiceType::options(),
            'statuses' => InvoiceStatus::options(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    /**
     * Printable invoice (opens in a new tab without the admin layout).
     */
    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load(['order.items', 'invoice:id,number', 'admin:id,name']);

        return Inertia::render('Invoices/Print', [
            'invoice' => (new InvoiceResource($invoice))->resolve($request),
            'order' => (new OrderResource($invoice->order))->resolve($request),
            'store' => $this->invoices->store(),
            'footer' => (string) $this->settings->get('invoice_footer'),
        ]);
    }

    public function pdf(Invoice $invoice): HttpResponse
    {
        return response($this->invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->fileName().'"',
        ]);
    }

    /**
     * Issue the order's invoice (or show the existing one).
     */
    public function store(Request $request, Order $order): RedirectResponse
    {
        $invoice = $this->invoices->issueFor($order, $this->admin($request));
        $this->toast("Invoice {$invoice->number} is ready.");

        return back();
    }

    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $this->invoices->void($invoice, $this->admin($request), $request->input('note'));
        $this->toast("Invoice {$invoice->number} was voided.");

        return back();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
