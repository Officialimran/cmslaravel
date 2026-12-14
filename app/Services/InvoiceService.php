<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Models\SiteOption;
use App\Services\Invoices\InvoicePdf;
use App\Services\Pricing\Money;
use Illuminate\Support\Facades\DB;

/**
 * Invoices and credit notes.
 *
 * An order has at most one invoice that is not void. It copies the order's customer details and
 * totals when issued and afterwards only its status changes, following the order's payment
 * status. Every refund of an invoiced order produces a credit note. Numbers come from a locked
 * counter per document type, so they are sequential without gaps or duplicates.
 *
 * @phpstan-import-type CreditLine from Invoice
 */
class InvoiceService
{
    public function __construct(
        private readonly StoreSettingsService $settings,
        private readonly SiteOptionService $siteOptions,
    ) {}

    /**
     * The order's invoice, issuing it when it has none (or only void ones).
     */
    public function issueFor(Order $order, ?Admin $admin = null): Invoice
    {
        return DB::transaction(function () use ($order, $admin): Invoice {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = $locked->invoices()->activeInvoices()->first();

            if ($existing !== null) {
                return $existing;
            }

            return $locked->invoices()->create([
                'type' => InvoiceType::Invoice,
                'number' => $this->nextNumber(InvoiceType::Invoice),
                'status' => InvoiceStatus::fromPayment($locked->payment_status),
                'currency' => $locked->currency,
                'customer_name' => $locked->customer_name,
                'customer_email' => $locked->customer_email,
                'billing_address' => $locked->billing_address,
                'subtotal' => $locked->subtotal,
                'discount_total' => $locked->coupon_discount,
                'shipping_total' => $locked->shipping_total,
                'tax_total' => $locked->tax_total,
                'grand_total' => $locked->grand_total,
                'admin_id' => $admin?->id,
                'issued_at' => now(),
            ]);
        });
    }

    /**
     * Issue the invoice automatically when the store setting asks for it at this moment
     * ("order": when the order is placed, "payment": once it is fully paid).
     */
    public function issueAutomatically(Order $order, string $moment): ?Invoice
    {
        return $this->settings->get('invoice_generation') === $moment ? $this->issueFor($order) : null;
    }

    /**
     * Record a refund on the order's invoice as a credit note. Orders without an invoice get none
     * (there is nothing to correct). Returned items are listed; any difference between their value
     * and the amount refunded (shipping, goodwill) is shown as an adjustment line.
     */
    public function creditNoteFor(Order $order, Payment $refund, ?ReturnRequest $return = null, ?Admin $admin = null): ?Invoice
    {
        return DB::transaction(function () use ($order, $refund, $return, $admin): ?Invoice {
            $invoice = $order->invoices()->activeInvoices()->first();

            if ($invoice === null) {
                return null;
            }

            $amount = (string) $refund->amount;
            $lines = $return !== null ? $this->returnLines($return) : [];
            $listed = array_reduce($lines, fn (string $sum, array $line): string => bcadd($sum, $line['total'], 2), '0.00');

            if (bccomp($listed, $amount, 2) !== 0) {
                $lines[] = [
                    'order_item_id' => null,
                    'product_name' => $lines === [] ? 'Refund' : 'Adjustment',
                    'variation_label' => null,
                    'sku' => null,
                    'quantity' => 1,
                    'total' => bcsub($amount, $listed, 2),
                ];
            }

            return $order->invoices()->create([
                'type' => InvoiceType::CreditNote,
                'number' => $this->nextNumber(InvoiceType::CreditNote),
                'status' => InvoiceStatus::Issued,
                'invoice_id' => $invoice->id,
                'payment_id' => $refund->id,
                'return_request_id' => $return?->id,
                'currency' => $order->currency,
                'customer_name' => $invoice->customer_name,
                'customer_email' => $invoice->customer_email,
                'billing_address' => $invoice->billing_address,
                'lines' => $lines,
                'subtotal' => $amount,
                'tax_total' => $this->taxShare($order, $amount),
                'grand_total' => $amount,
                'note' => $refund->note,
                'admin_id' => $admin?->id,
                'issued_at' => now(),
            ]);
        });
    }

    /**
     * Bring the order's invoice status in line with its payment status. An unpaid invoice of a
     * cancelled or failed order becomes void. Call with the order locked.
     */
    public function syncStatus(Order $order): void
    {
        $invoice = $order->invoices()->activeInvoices()->first();

        if ($invoice === null) {
            return;
        }

        $voids = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Failed], true) && bccomp((string) $order->amount_paid, '0', 2) === 0;
        $status = $voids ? InvoiceStatus::Void : InvoiceStatus::fromPayment($order->payment_status);

        if ($invoice->status !== $status) {
            $invoice->forceFill(['status' => $status, 'voided_at' => $voids ? now() : null])->save();
        }
    }

    /**
     * Void an invoice issued by mistake. Only invoices with no money held against them can be
     * voided; a new one can then be issued.
     *
     * @throws ActionNotAllowedException
     */
    public function void(Invoice $invoice, ?Admin $admin, ?string $note = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $admin, $note): Invoice {
            /** @var Order $order */
            $order = Order::query()->whereKey($invoice->order_id)->lockForUpdate()->firstOrFail();
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCreditNote() || $locked->isVoid()) {
                throw new ActionNotAllowedException('Only a current invoice can be voided.');
            }

            if (bccomp($order->refundableAmount(), '0', 2) > 0) {
                throw new ActionNotAllowedException('This order has payments. Refund them before voiding the invoice.');
            }

            $locked->forceFill([
                'status' => InvoiceStatus::Void,
                'voided_at' => now(),
                'note' => trim(($locked->note ? $locked->note.' ' : '').'Voided'.($admin ? " by {$admin->name}" : '').($note ? ": {$note}" : '.')),
            ])->save();

            return $invoice->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * The document as a PDF file.
     */
    public function pdf(Invoice $invoice): string
    {
        $invoice->loadMissing(['order.items', 'invoice:id,number']);

        return (new InvoicePdf($invoice, $this->store(), (string) $this->settings->get('invoice_footer')))->render();
    }

    /**
     * Seller details printed on invoices.
     *
     * @return array{name: string, address: string|null, phone: string|null, email: string|null}
     */
    public function store(): array
    {
        $details = $this->settings->details();
        $options = $this->siteOptions->forWebsite();

        return [
            'name' => $details['name'],
            'address' => $details['address'] ?? $options['addresses']['general'] ?? null,
            'phone' => $details['phone'] ?? $options['contact']['phone_1'] ?? null,
            'email' => $details['email'] ?? $options['contact']['email_1'] ?? null,
        ];
    }

    /**
     * @return list<CreditLine>
     */
    private function returnLines(ReturnRequest $return): array
    {
        return $return->loadMissing('items.orderItem')->items
            ->map(fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'product_name' => $item->orderItem->product_name,
                'variation_label' => $item->orderItem->variation_label,
                'sku' => $item->orderItem->sku,
                'quantity' => $item->quantity,
                'total' => (string) $item->refund_total,
            ])
            ->values()
            ->all();
    }

    /**
     * The tax included in a refund, in the same proportion as in the order.
     */
    private function taxShare(Order $order, string $amount): string
    {
        $total = Money::toMinor($order->grand_total);

        if ($total <= 0) {
            return '0.00';
        }

        return Money::fromMinor(intdiv(Money::toMinor($amount) * Money::toMinor($order->tax_total) * 2 + $total, $total * 2));
    }

    /**
     * Next number of the type's series (prefix + 6 digits), from a counter locked for the update.
     */
    private function nextNumber(InvoiceType $type): string
    {
        $key = "sequence.{$type->value}";
        SiteOption::query()->createOrFirst(['key' => $key], ['value' => 0]);

        /** @var SiteOption $counter */
        $counter = SiteOption::query()->where('key', $key)->lockForUpdate()->firstOrFail();
        $next = (int) $counter->value + 1;
        $counter->forceFill(['value' => $next])->save();

        $prefix = (string) $this->settings->get($type === InvoiceType::Invoice ? 'invoice_prefix' : 'credit_note_prefix');

        return $prefix.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
