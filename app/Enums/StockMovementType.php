<?php

namespace App\Enums;

/**
 * Why stock changed. Positive types add stock, negative types remove it; an adjustment
 * can go either way (it sets the counted quantity).
 */
enum StockMovementType: string
{
    case Initial = 'initial';
    case StockIn = 'stock_in';
    case StockOut = 'stock_out';
    case Adjustment = 'adjustment';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Sale = 'sale';
    case Return = 'return';
    case Cancellation = 'cancellation';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Opening balance',
            self::StockIn => 'Stock in',
            self::StockOut => 'Stock out',
            self::Adjustment => 'Adjustment',
            self::TransferIn => 'Transfer in',
            self::TransferOut => 'Transfer out',
            self::Sale => 'Sale',
            self::Return => 'Customer return',
            self::Cancellation => 'Order cancelled',
        };
    }

    /**
     * Types an admin can record by hand on the stock entry page.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::StockIn, self::StockOut, self::Adjustment];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
