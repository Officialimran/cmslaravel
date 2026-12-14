<?php

namespace App\Enums;

/**
 * Whether the customer sends the items back, or only asks for money back (for example for a
 * damaged item that is not worth returning).
 */
enum ReturnType: string
{
    case Return = 'return';
    case RefundOnly = 'refund_only';

    public function label(): string
    {
        return match ($this) {
            self::Return => 'Return and refund',
            self::RefundOnly => 'Refund only',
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
