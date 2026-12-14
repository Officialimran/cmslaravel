import type { AddressSnapshot, CouponState, InvoiceStatus, OrderStatus, PaymentStatus, PaymentTransactionStatus, ReturnStatus, ReviewStatus, ShipmentStatus } from '@admin/types';

type BadgeColor = 'gray' | 'green' | 'red' | 'amber' | 'indigo' | 'sky';

export const orderStatusColor: Record<OrderStatus, BadgeColor> = {
    pending: 'amber',
    confirmed: 'sky',
    processing: 'indigo',
    on_hold: 'gray',
    shipped: 'sky',
    delivered: 'green',
    cancelled: 'red',
    refunded: 'gray',
    failed: 'red',
};

export const paymentStatusColor: Record<PaymentStatus, BadgeColor> = {
    pending: 'amber',
    partially_paid: 'sky',
    paid: 'green',
    partially_refunded: 'sky',
    refunded: 'gray',
    failed: 'red',
};

export const transactionStatusColor: Record<PaymentTransactionStatus, BadgeColor> = {
    pending: 'amber',
    completed: 'green',
    failed: 'red',
};

export const shipmentStatusColor: Record<ShipmentStatus, BadgeColor> = {
    pending: 'gray',
    in_transit: 'sky',
    out_for_delivery: 'indigo',
    delivered: 'green',
    failed: 'red',
    returned: 'amber',
};

export const couponStateColor: Record<CouponState, BadgeColor> = {
    active: 'green',
    scheduled: 'sky',
    expired: 'gray',
    used_up: 'amber',
    inactive: 'red',
};

export const invoiceStatusColor: Record<InvoiceStatus, BadgeColor> = {
    unpaid: 'amber',
    partially_paid: 'sky',
    paid: 'green',
    partially_refunded: 'sky',
    refunded: 'gray',
    issued: 'indigo',
    void: 'red',
};

export const returnStatusColor: Record<ReturnStatus, BadgeColor> = {
    requested: 'amber',
    approved: 'sky',
    received: 'indigo',
    completed: 'green',
    rejected: 'red',
    cancelled: 'gray',
};

export const reviewStatusColor: Record<ReviewStatus, BadgeColor> = {
    pending: 'amber',
    approved: 'green',
    rejected: 'red',
};

/** Address lines for display, skipping empty parts. */
export function addressLines(address: AddressSnapshot | null | undefined): string[] {
    if (!address) {
        return [];
    }

    const name = [address.first_name, address.last_name].filter(Boolean).join(' ');
    const cityLine = [address.city, address.state, address.postcode].filter(Boolean).join(', ');

    return [name, address.company, address.address_line_1, address.address_line_2, cityLine, address.country].filter((line): line is string => Boolean(line));
}
