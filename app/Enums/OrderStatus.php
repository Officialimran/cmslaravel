<?php

namespace App\Enums;

/**
 * Order lifecycle. Cancelled, refunded and failed orders are final.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case OnHold = 'on_hold';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Processing => 'Processing',
            self::OnHold => 'On hold',
            self::Shipped => 'Shipped',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
            self::Refunded => 'Refunded',
            self::Failed => 'Failed',
        };
    }

    /**
     * Statuses this one may move to.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Processing, self::OnHold, self::Cancelled, self::Failed],
            self::Confirmed => [self::Processing, self::OnHold, self::Shipped, self::Cancelled],
            self::Processing => [self::OnHold, self::Shipped, self::Cancelled],
            self::OnHold => [self::Pending, self::Confirmed, self::Processing, self::Cancelled, self::Failed],
            self::Shipped => [self::Delivered, self::OnHold],
            self::Delivered => [self::Refunded],
            self::Cancelled, self::Refunded, self::Failed => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->transitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->transitions() === [];
    }

    /**
     * Moving to this status offers to put the ordered items back in stock.
     */
    public function releasesStock(): bool
    {
        return in_array($this, [self::Cancelled, self::Failed, self::Refunded], true);
    }

    /**
     * Whether stock is put back by default when moving to this status. Refunded orders were
     * usually delivered, so their items only return to stock when the admin says so.
     */
    public function restocksByDefault(): bool
    {
        return in_array($this, [self::Cancelled, self::Failed], true);
    }

    /**
     * Orders that count towards sales and customer spending.
     *
     * @return list<self>
     */
    public static function counted(): array
    {
        return [self::Pending, self::Confirmed, self::Processing, self::OnHold, self::Shipped, self::Delivered];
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
        return array_map(fn (self $status): array => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
