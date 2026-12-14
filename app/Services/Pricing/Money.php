<?php

namespace App\Services\Pricing;

/**
 * Conversions between DECIMAL(12,2) amounts and integer minor units (paisa / cents).
 * All pricing arithmetic happens on integers so no floating-point drift can reach a total.
 */
final class Money
{
    /**
     * "1250.50" → 125050. Rounds half up to the nearest minor unit.
     */
    public static function toMinor(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        $amount = is_string($amount) ? trim($amount) : (string) $amount;

        if (preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $amount, $parts) === 1) {
            $fraction = str_pad($parts[3] ?? '', 3, '0');
            $minor = ((int) $parts[2]) * 100 + (int) substr($fraction, 0, 2);

            if ((int) $fraction[2] >= 5) {
                $minor++;
            }

            return $parts[1] === '-' ? -$minor : $minor;
        }

        return (int) round(((float) $amount) * 100);
    }

    /**
     * 125050 → "1250.50".
     */
    public static function fromMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return sprintf('%s%d.%02d', $sign, intdiv($minor, 100), $minor % 100);
    }
}
