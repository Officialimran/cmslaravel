<?php

namespace App\Enums;

/**
 * Where an invoice stands. Invoices follow their order's payment status; credit notes are
 * simply issued. A void document is kept for the record but no longer counts.
 */
enum InvoiceStatus: string
{
    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
    case Issued = 'issued';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::PartiallyPaid => 'Partially paid',
            self::Paid => 'Paid',
            self::PartiallyRefunded => 'Partially refunded',
            self::Refunded => 'Refunded',
            self::Issued => 'Issued',
            self::Void => 'Void',
        };
    }

    /**
     * The invoice status matching an order's payment status.
     */
    public static function fromPayment(PaymentStatus $status): self
    {
        return match ($status) {
            PaymentStatus::Paid => self::Paid,
            PaymentStatus::PartiallyPaid => self::PartiallyPaid,
            PaymentStatus::PartiallyRefunded => self::PartiallyRefunded,
            PaymentStatus::Refunded => self::Refunded,
            default => self::Unpaid,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
