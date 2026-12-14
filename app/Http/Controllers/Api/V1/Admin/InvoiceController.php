<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Invoices and credit notes. Route permissions: invoices.view (list, show, PDF), invoices.create
 * (issue, void).
 */
class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices) {}

    /**
     * Filters: search, type (invoice|credit_note), status, from, to. Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return InvoiceResource::collection(
            Invoice::query()
                ->with(['order:id,order_number', 'invoice:id,number'])
                ->filter($request->only(Invoice::FILTERS))
                ->latest('issued_at')
                ->latest('id')
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        return new InvoiceResource($invoice->load(['order:id,order_number', 'invoice:id,number', 'admin:id,name']));
    }

    public function pdf(Invoice $invoice): Response
    {
        return response($this->invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->fileName().'"',
        ]);
    }

    /**
     * Issue the order's invoice; returns the existing one (200) when it already has one.
     */
    public function store(Request $request, Order $order): JsonResponse
    {
        $invoice = $this->invoices->issueFor($order, $this->admin($request));

        return (new InvoiceResource($invoice))->response()->setStatusCode($invoice->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function void(Request $request, Invoice $invoice): InvoiceResource
    {
        $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        return new InvoiceResource($this->invoices->void($invoice, $this->admin($request), $request->input('note')));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
