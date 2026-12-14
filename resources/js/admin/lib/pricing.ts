import type { DiscountType } from '@admin/types';

/**
 * Live price preview for the product form. Mirrors App\Services\Pricing\PricingService
 * (integer minor units, half-up rounding, discount capped at the base price) so the admin
 * sees what the storefront will charge. Display only: the server recalculates every price.
 */
export function toMinor(value: string | number | null | undefined): number {
    if (value === null || value === undefined || value === '') {
        return 0;
    }

    const amount = Number(value);

    return Number.isFinite(amount) ? Math.round(amount * 100) : 0;
}

export function fromMinor(minor: number): string {
    return (minor / 100).toFixed(2);
}

export interface PricePreview {
    base: string;
    discount: string;
    final: string;
    isDiscounted: boolean;
}

export function previewPrice(base: string | number | null | undefined, type: DiscountType | '' | null, value: string | number | null | undefined): PricePreview {
    const baseMinor = Math.max(0, toMinor(base));
    const valueMinor = toMinor(value);
    let discountMinor = 0;

    if (type && valueMinor > 0) {
        discountMinor = type === 'percentage' ? Math.floor((baseMinor * Math.min(valueMinor, 10_000) + 5_000) / 10_000) : valueMinor;
    }

    discountMinor = Math.min(discountMinor, baseMinor);

    return {
        base: fromMinor(baseMinor),
        discount: fromMinor(discountMinor),
        final: fromMinor(baseMinor - discountMinor),
        isDiscounted: discountMinor > 0,
    };
}

/** Whether a discount window is open at the given moment (both bounds optional). */
export function isDiscountWindowOpen(startsAt: string | null | undefined, endsAt: string | null | undefined, at = new Date()): boolean {
    if (startsAt && new Date(startsAt) > at) {
        return false;
    }

    return !(endsAt && new Date(endsAt) < at);
}
