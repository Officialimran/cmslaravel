<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * An invoice for an order, or a credit note for money given back against one. Customer details
 * and totals are copied when the document is issued and never change afterwards (only the
 * status does). An invoice's lines are its order's items; a credit note keeps its own lines.
 *
 * @phpstan-type CreditLine array{order_item_id: int|null, product_name: string, variation_label: string|null, sku: string|null, quantity: int, total: string}
 */
#[Fillable([
    'order_id', 'type', 'number', 'status', 'invoice_id', 'payment_id', 'return_request_id', 'currency', 'customer_name',
    'customer_email', 'billing_address', 'lines', 'subtotal', 'discount_total', 'shipping_total', 'tax_total', 'grand_total',
    'note', 'admin_id', 'issued_at', 'voided_at',
])]
class Invoice extends Model
{
    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'type', 'status', 'from', 'to'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'billing_address' => 'array',
            'lines' => 'array',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The invoice a credit note corrects.
     *
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'invoice_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'invoice_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<ReturnRequest, $this>
     */
    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class)->withTrashed();
    }

    public function isCreditNote(): bool
    {
        return $this->type === InvoiceType::CreditNote;
    }

    public function isVoid(): bool
    {
        return $this->status === InvoiceStatus::Void;
    }

    /**
     * File name for the PDF download, e.g. "INV-000123.pdf".
     */
    public function fileName(): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', $this->number).'.pdf';
    }

    /**
     * Invoices only (not credit notes) that are not void.
     *
     * @param  Builder<Invoice>  $query
     */
    #[Scope]
    protected function activeInvoices(Builder $query): void
    {
        $query->where('type', InvoiceType::Invoice)->where('status', '!=', InvoiceStatus::Void);
    }

    /**
     * @param  Builder<Invoice>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhere('customer_email', 'like', "%{$search}%")
                ->orWhereHas('order', fn (Builder $query) => $query->where('order_number', 'like', "%{$search}%"))))
            ->when(InvoiceType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, InvoiceType $type) => $query->where('type', $type))
            ->when(InvoiceStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, InvoiceStatus $status) => $query->where('status', $status))
            ->when($this->date($filters['from'] ?? null), fn (Builder $query, Carbon $from) => $query->where('issued_at', '>=', $from->startOfDay()))
            ->when($this->date($filters['to'] ?? null), fn (Builder $query, Carbon $to) => $query->where('issued_at', '<=', $to->endOfDay()));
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
