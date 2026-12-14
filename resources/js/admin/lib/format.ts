const dateFormatter = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });
const dateTimeFormatter = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });

export function formatDate(value: string | null | undefined): string {
    return value ? dateFormatter.format(new Date(value)) : '—';
}

export function formatDateTime(value: string | null | undefined): string {
    return value ? dateTimeFormatter.format(new Date(value)) : 'Never';
}

/** Convert an ISO timestamp to the value format of <input type="datetime-local">. */
export function toDateTimeLocal(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);
    const offset = date.getTimezoneOffset() * 60_000;

    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

/** Convert an <input type="datetime-local"> value back to an ISO timestamp. */
export function fromDateTimeLocal(value: string): string | null {
    return value ? new Date(value).toISOString() : null;
}

export function titleCase(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

/** How the store displays its own currency (Store settings → Currency). */
export interface MoneyFormat {
    code: string;
    /** Custom symbol; empty uses the currency's usual symbol. */
    symbol: string;
    position: 'left' | 'right' | 'left_space' | 'right_space';
    decimals: number;
    thousand_separator: string;
    decimal_separator: string;
}

let storeFormat: MoneyFormat | null = null;

/** Called with the shared `store.currency` prop whenever a page loads. */
export function setMoneyFormat(format: MoneyFormat | null | undefined): void {
    storeFormat = format ?? null;
}

/** The currency's usual narrow symbol ("BDT" → "৳", "USD" → "$"), or the code itself. */
export function currencySymbol(code: string): string {
    try {
        const part = new Intl.NumberFormat('en', { style: 'currency', currency: code, currencyDisplay: 'narrowSymbol' })
            .formatToParts(0)
            .find((item) => item.type === 'currency');

        return part?.value ?? code;
    } catch {
        return code;
    }
}

/** Format an amount with an explicit store money format. */
export function formatMoneyWith(value: string | number, format: MoneyFormat): string {
    const amount = Number(value);
    const [whole = '0', fraction] = Math.abs(amount).toFixed(format.decimals).split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, format.thousand_separator);
    const number = fraction ? `${grouped}${format.decimal_separator}${fraction}` : grouped;
    const symbol = format.symbol || currencySymbol(format.code);
    const space = format.position.endsWith('_space') ? ' ' : '';
    const formatted = format.position.startsWith('right') ? `${number}${space}${symbol}` : `${symbol}${space}${number}`;

    return amount < 0 ? `-${formatted}` : formatted;
}

/**
 * Format a decimal money string ("12.50"). Amounts in the store currency follow the store's
 * display settings; other currencies (older orders) use the browser's standard format.
 */
export function formatMoney(value: string | number | null | undefined, currency = 'USD'): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (storeFormat && storeFormat.code === currency.toUpperCase()) {
        return formatMoneyWith(value, storeFormat);
    }

    try {
        return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(Number(value));
    } catch {
        return `${currency} ${Number(value).toFixed(2)}`;
    }
}

/** "partially_paid" → "Partially paid". */
export function humanize(value: string | null | undefined): string {
    return value ? titleCase(value.replaceAll('_', ' ')) : '—';
}
