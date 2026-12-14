<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Guest order lookup: the order number plus the access key returned at checkout.
 * Signed-in customers use /user/orders instead.
 */
class ShopOrderController extends Controller
{
    public function show(Request $request, string $orderNumber): OrderResource
    {
        return new OrderResource($this->find($request, $orderNumber)->load(['items', 'statusHistory', 'payments', 'shipments.courier', 'shipments.events', 'invoices']));
    }

    /**
     * Download one of the order's invoices or credit notes as PDF (same ?key= as the order).
     */
    public function invoice(Request $request, InvoiceService $invoices, string $orderNumber, string $invoiceNumber): Response
    {
        $invoice = $this->find($request, $orderNumber)->invoices()->where('number', $invoiceNumber)->firstOrFail();

        return response($invoices->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->fileName().'"',
        ]);
    }

    private function find(Request $request, string $orderNumber): Order
    {
        $order = Order::query()->where('order_number', $orderNumber)->whereNull('user_id')->first();

        abort_unless($order?->acceptsAccessKey($request->query('key')) ?? false, 404);

        return $order;
    }
}
