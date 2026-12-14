<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use App\Models\OrderItem;

/**
 * Lays out an invoice or credit note as an A4 PDF: seller and customer details, the items with
 * their discounts and tax, the totals and a tax breakdown.
 */
class InvoicePdf
{
    private const LEFT = 40;

    private const RIGHT = 555;

    private const BOTTOM = 790;

    private const MUTED = [0.39, 0.45, 0.55];

    private PdfDocument $pdf;

    private float $y = 0;

    /**
     * @param  array{name: string, address: string|null, phone: string|null, email: string|null}  $store
     */
    public function __construct(
        private readonly Invoice $invoice,
        private readonly array $store,
        private readonly string $footer = '',
    ) {
        $this->pdf = new PdfDocument("{$invoice->type->label()} {$invoice->number}");
    }

    public function render(): string
    {
        $this->pdf->addPage();
        $this->header();
        $this->parties();

        if ($this->invoice->isCreditNote()) {
            $this->creditLines();
            $this->creditTotals();
        } else {
            $this->itemLines();
            $this->invoiceTotals();
            $this->taxBreakdown();
        }

        $this->closing();

        return $this->pdf->output();
    }

    private function header(): void
    {
        $invoice = $this->invoice;
        $order = $invoice->order;

        $this->pdf->text(self::LEFT, 40, $this->store['name'], 18, true);
        $y = 64;

        foreach (array_filter([$this->store['address'], $this->store['phone'], $this->store['email']]) as $detail) {
            foreach ($this->pdf->wrap($detail, 240, 8.5) as $line) {
                $this->pdf->text(self::LEFT, $y, $line, 8.5, false, self::MUTED);
                $y += 11;
            }
        }

        $title = mb_strtoupper($invoice->type->label());
        $this->pdf->text(330, 40, $title, 16, true, [0.31, 0.27, 0.9], 'right', self::RIGHT - 330);

        $details = [
            'Number' => $invoice->number,
            'Date' => $invoice->issued_at->format('d M Y'),
            'Order' => $order->order_number,
            'Order date' => $order->placed_at?->format('d M Y'),
            'Status' => $invoice->status->label(),
        ];

        if ($invoice->isCreditNote() && $invoice->invoice !== null) {
            $details = ['Number' => $invoice->number, 'Date' => $invoice->issued_at->format('d M Y'), 'For invoice' => $invoice->invoice->number, 'Order' => $order->order_number];
        }

        $detailY = 64;

        foreach (array_filter($details) as $label => $value) {
            $this->pdf->text(380, $detailY, $label, 8.5, false, self::MUTED);
            $this->pdf->text(450, $detailY, (string) $value, 8.5, true, [0.12, 0.16, 0.23], 'right', self::RIGHT - 450);
            $detailY += 12;
        }

        $this->y = max($y, $detailY) + 14;
        $this->pdf->line(self::LEFT, $this->y, self::RIGHT, $this->y);
        $this->y += 14;
    }

    private function parties(): void
    {
        $order = $this->invoice->order;
        $billTo = [...$this->addressLines($this->invoice->billing_address), $this->invoice->customer_email, $order->customer_phone];
        $shipTo = $this->addressLines($order->shipping_address);

        $this->pdf->text(self::LEFT, $this->y, 'BILL TO', 8, true, self::MUTED);
        $this->pdf->text(300, $this->y, 'SHIP TO', 8, true, self::MUTED);
        $top = $this->y + 13;

        $left = $top;
        foreach (array_filter($billTo) as $line) {
            $this->pdf->text(self::LEFT, $left, (string) $line, 9);
            $left += 12;
        }

        $right = $top;
        foreach (array_filter($shipTo) as $line) {
            $this->pdf->text(300, $right, (string) $line, 9);
            $right += 12;
        }

        $this->y = max($left, $right) + 16;
    }

    /**
     * Columns: item, qty, unit price, discount, tax, total.
     */
    private function itemLines(): void
    {
        $order = $this->invoice->order;
        $columns = $this->tableHeader(['Item', 'Qty', 'Unit price', 'Discount', 'Tax', 'Total']);

        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $details = array_filter([
                $item->variation_label,
                $item->sku ? "SKU {$item->sku}" : null,
                $item->tax_label ? $this->taxName($item) : null,
            ]);
            $nameLines = $this->pdf->wrap($item->product_name, $columns[1] - $columns[0] - 8, 9);
            $height = count($nameLines) * 11 + ($details !== [] ? 11 : 0) + 8;
            $this->ensureSpace($height);

            $y = $this->y;
            foreach ($nameLines as $line) {
                $this->pdf->text($columns[0], $y, $line, 9);
                $y += 11;
            }
            if ($details !== []) {
                $this->pdf->text($columns[0], $y, implode(' · ', $details), 7.5, false, self::MUTED);
            }

            $discount = bcadd(bcmul((string) $item->discount_amount, (string) $item->quantity, 2), (string) $item->coupon_discount, 2);
            $this->cells($columns, $this->y, [
                (string) $item->quantity,
                $this->money($item->unit_price),
                bccomp($discount, '0', 2) > 0 ? '-'.$this->money($discount) : '-',
                $this->money($item->tax_amount),
                $this->money(bcsub((string) $item->line_total, (string) $item->coupon_discount, 2)),
            ]);

            $this->y += $height;
            $this->pdf->line(self::LEFT, $this->y - 4, self::RIGHT, $this->y - 4, 0.9, 0.4);
        }
    }

    private function invoiceTotals(): void
    {
        $invoice = $this->invoice;
        $order = $invoice->order;
        $productDiscounts = $order->items->reduce(fn (string $sum, OrderItem $item): string => bcadd($sum, bcmul((string) $item->discount_amount, (string) $item->quantity, 2), 2), '0.00');

        $rows = [
            ['Subtotal', $this->money($invoice->subtotal), false],
        ];

        if (bccomp($productDiscounts, '0', 2) > 0) {
            $rows[] = ['Product discounts (in prices)', '-'.$this->money($productDiscounts), false];
        }

        if (bccomp((string) $invoice->discount_total, '0', 2) > 0) {
            $rows[] = ['Coupon'.($order->coupon_code ? " {$order->coupon_code}" : ''), '-'.$this->money($invoice->discount_total), false];
        }

        $rows[] = ['Shipping'.($order->shipping_method_name ? " ({$order->shipping_method_name})" : ''), $this->money($invoice->shipping_total), false];

        if (bccomp((string) $order->shipping_tax, '0', 2) > 0) {
            $rows[] = ['Tax on shipping', $this->money($order->shipping_tax), false];
        }

        $rows[] = [$order->prices_include_tax ? 'Tax (included in prices)' : 'Tax', $this->money(bcsub((string) $invoice->tax_total, (string) $order->shipping_tax, 2)), false];
        $rows[] = ['Total', $this->money($invoice->grand_total), true];
        $rows[] = ['Paid', $this->money($order->amount_paid), false];

        if (bccomp((string) $order->amount_refunded, '0', 2) > 0) {
            $rows[] = ['Refunded', '-'.$this->money($order->amount_refunded), false];
        }

        $rows[] = ['Balance due', $this->money($order->balanceDue()), true];

        $this->totalsBlock($rows);
    }

    private function creditLines(): void
    {
        $columns = $this->tableHeader(['Item', 'Qty', '', '', '', 'Credited']);

        foreach ($this->invoice->lines ?? [] as $line) {
            $details = array_filter([$line['variation_label'] ?? null, ! empty($line['sku']) ? "SKU {$line['sku']}" : null]);
            $height = 11 + ($details !== [] ? 11 : 0) + 8;
            $this->ensureSpace($height);

            $this->pdf->text($columns[0], $this->y, (string) $line['product_name'], 9);
            if ($details !== []) {
                $this->pdf->text($columns[0], $this->y + 11, implode(' · ', $details), 7.5, false, self::MUTED);
            }

            $this->cells($columns, $this->y, [(string) $line['quantity'], '', '', '', $this->money($line['total'])]);
            $this->y += $height;
            $this->pdf->line(self::LEFT, $this->y - 4, self::RIGHT, $this->y - 4, 0.9, 0.4);
        }
    }

    private function creditTotals(): void
    {
        $this->totalsBlock([
            ['Total credited', $this->money($this->invoice->grand_total), true],
            ['Of which tax', $this->money($this->invoice->tax_total), false],
        ]);
    }

    /**
     * Item tax per rate, plus tax on shipping.
     */
    private function taxBreakdown(): void
    {
        $order = $this->invoice->order;
        $groups = [];

        foreach ($order->items as $item) {
            if (bccomp((string) $item->tax_amount, '0', 2) <= 0) {
                continue;
            }

            $key = $this->taxName($item);
            $net = bcsub((string) $item->line_total, (string) $item->coupon_discount, 2);
            $taxable = $order->prices_include_tax ? bcsub($net, (string) $item->tax_amount, 2) : $net;
            $groups[$key] ??= ['taxable' => '0.00', 'tax' => '0.00'];
            $groups[$key]['taxable'] = bcadd($groups[$key]['taxable'], $taxable, 2);
            $groups[$key]['tax'] = bcadd($groups[$key]['tax'], (string) $item->tax_amount, 2);
        }

        if (bccomp((string) $order->shipping_tax, '0', 2) > 0) {
            $groups['Shipping'] = ['taxable' => (string) $order->shipping_total, 'tax' => (string) $order->shipping_tax];
        }

        if ($groups === []) {
            return;
        }

        $this->ensureSpace(30 + count($groups) * 13);
        $this->pdf->text(self::LEFT, $this->y, 'TAX BREAKDOWN', 8, true, self::MUTED);
        $this->y += 13;

        foreach ($groups as $label => $amounts) {
            $this->pdf->text(self::LEFT, $this->y, $label, 8.5);
            $this->pdf->text(200, $this->y, 'Taxable '.$this->money($amounts['taxable']), 8.5, false, self::MUTED, 'right', 120);
            $this->pdf->text(330, $this->y, 'Tax '.$this->money($amounts['tax']), 8.5, false, [0.12, 0.16, 0.23], 'right', 90);
            $this->y += 13;
        }

        $this->y += 8;
    }

    private function closing(): void
    {
        $invoice = $this->invoice;
        $notes = array_filter([
            $invoice->isCreditNote() && $invoice->note ? "Note: {$invoice->note}" : null,
            ! $invoice->isCreditNote() && $invoice->isVoid() ? 'This invoice is void.' : null,
            $this->footer !== '' ? $this->footer : null,
        ]);

        foreach ($notes as $note) {
            foreach ($this->pdf->wrap($note, self::RIGHT - self::LEFT, 8.5) as $line) {
                $this->ensureSpace(12);
                $this->pdf->text(self::LEFT, $this->y, $line, 8.5, false, self::MUTED);
                $this->y += 12;
            }
        }
    }

    /**
     * Draw the table heading and return each column's left edge (last entry: right edge).
     *
     * @param  list<string>  $labels
     * @return list<float>
     */
    private function tableHeader(array $labels): array
    {
        $columns = [self::LEFT + 6, 300, 335, 400, 460, 505, self::RIGHT - 6];
        $this->ensureSpace(40);
        $this->pdf->box(self::LEFT, $this->y - 5, self::RIGHT - self::LEFT, 20);

        foreach ($labels as $index => $label) {
            $index === 0
                ? $this->pdf->text($columns[0], $this->y, $label, 8, true, self::MUTED)
                : $this->pdf->text($columns[$index], $this->y, $label, 8, true, self::MUTED, 'right', $columns[$index + 1] - $columns[$index]);
        }

        $this->y += 22;

        return $columns;
    }

    /**
     * Right-aligned values for the numeric columns of a row.
     *
     * @param  list<float>  $columns
     * @param  list<string>  $values
     */
    private function cells(array $columns, float $y, array $values): void
    {
        foreach ($values as $offset => $value) {
            $index = $offset + 1;
            $this->pdf->text($columns[$index], $y, $value, 9, false, [0.12, 0.16, 0.23], 'right', $columns[$index + 1] - $columns[$index]);
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: bool}>  $rows
     */
    private function totalsBlock(array $rows): void
    {
        $this->y += 6;
        $this->ensureSpace(count($rows) * 15 + 10);

        foreach ($rows as [$label, $value, $strong]) {
            if ($strong) {
                $this->pdf->line(330, $this->y - 3, self::RIGHT, $this->y - 3, 0.75);
            }

            $this->pdf->text(330, $this->y, $label, $strong ? 10 : 9, $strong, $strong ? [0.12, 0.16, 0.23] : self::MUTED);
            $this->pdf->text(450, $this->y, $value, $strong ? 10 : 9, $strong, [0.12, 0.16, 0.23], 'right', self::RIGHT - 450 - 6);
            $this->y += $strong ? 17 : 14;
        }

        $this->pdf->text(self::LEFT, $this->y - 14, "Amounts in {$this->invoice->currency}", 8, false, self::MUTED);
        $this->y += 14;
    }

    private function ensureSpace(float $height): void
    {
        if ($this->y + $height > self::BOTTOM) {
            $this->pdf->addPage();
            $this->pdf->text(self::LEFT, 40, "{$this->invoice->type->label()} {$this->invoice->number} (continued)", 9, true, self::MUTED);
            $this->y = 64;
        }
    }

    /**
     * @param  array<string, mixed>|null  $address
     * @return list<string>
     */
    private function addressLines(?array $address): array
    {
        if ($address === null) {
            return [];
        }

        $name = trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? ''));
        $city = implode(', ', array_filter([$address['city'] ?? null, $address['state'] ?? null, $address['postcode'] ?? null]));

        return array_values(array_filter([$name, $address['company'] ?? null, $address['address_line_1'] ?? null, $address['address_line_2'] ?? null, $city, $address['country'] ?? null]));
    }

    private function money(string|int|float|null $amount): string
    {
        return number_format((float) $amount, 2);
    }

    /**
     * "VAT 15%": the tax label, with the rate added when the label does not already show it.
     */
    private function taxName(OrderItem $item): string
    {
        $label = $item->tax_label ?? 'Tax';

        return str_contains($label, '%') ? $label : $label.' '.$this->rate($item->tax_rate);
    }

    private function rate(mixed $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 4, '.', ''), '0'), '.').'%';
    }
}
