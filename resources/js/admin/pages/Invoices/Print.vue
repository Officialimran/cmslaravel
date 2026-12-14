<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatDate, formatMoney } from '@admin/lib/format';
import { addressLines } from '@admin/lib/orders';
import type { Invoice, Order, OrderItem } from '@admin/types';

/** Printable invoice or credit note (opens in a new tab without the admin layout). */
const props = defineProps<{
    invoice: Invoice;
    order: Order;
    store: { name: string; address: string | null; phone: string | null; email: string | null };
    footer: string;
}>();

const money = (value: string | number | null | undefined): string => formatMoney(value, props.invoice.currency);
const isCredit = computed(() => props.invoice.type === 'credit_note');
const items = computed<OrderItem[]>(() => props.order.items ?? []);

const lineDiscount = (item: OrderItem): number => Number(item.discount_amount) * item.quantity + Number(item.coupon_discount ?? 0);
const lineNet = (item: OrderItem): number => Number(item.line_total) - Number(item.coupon_discount ?? 0);
const taxName = (item: OrderItem): string => {
    const label = item.tax_label ?? 'Tax';

    return label.includes('%') ? label : `${label} ${Number(item.tax_rate)}%`;
};

const productDiscounts = computed(() => items.value.reduce((sum, item) => sum + Number(item.discount_amount) * item.quantity, 0));

/** Item tax per rate, plus tax on shipping. */
const taxGroups = computed(() => {
    const groups = new Map<string, { taxable: number; tax: number }>();

    for (const item of items.value) {
        if (Number(item.tax_amount) <= 0) {
            continue;
        }

        const name = taxName(item);
        const group = groups.get(name) ?? { taxable: 0, tax: 0 };
        group.taxable += props.order.prices_include_tax ? lineNet(item) - Number(item.tax_amount) : lineNet(item);
        group.tax += Number(item.tax_amount);
        groups.set(name, group);
    }

    if (Number(props.order.shipping_tax) > 0) {
        groups.set('Shipping', { taxable: Number(props.order.shipping_total), tax: Number(props.order.shipping_tax) });
    }

    return [...groups.entries()];
});

function printPage(): void {
    window.print();
}
</script>

<template>
    <Head :title="`${invoice.type_label} ${invoice.number}`" />
    <div class="mx-auto max-w-3xl bg-white p-8 text-sm text-slate-800 print:p-0">
        <div class="mb-6 flex justify-end gap-2 print:hidden">
            <a :href="`/admin/invoices/${invoice.id}/pdf`" class="rounded-lg border border-slate-300 px-4 py-2 font-medium text-slate-700 hover:bg-slate-50">Download PDF</a>
            <button type="button" class="rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-500" @click="printPage">Print</button>
        </div>

        <p v-if="invoice.status === 'void'" class="mb-4 rounded-lg bg-rose-50 px-4 py-2 text-center font-semibold text-rose-700">This invoice is void.</p>

        <header class="flex items-start justify-between border-b border-slate-300 pb-4">
            <div>
                <p class="text-xl font-bold text-slate-900">{{ store.name }}</p>
                <p v-for="detail in [store.address, store.phone, store.email].filter(Boolean)" :key="detail ?? ''" class="text-slate-500">{{ detail }}</p>
            </div>
            <div class="text-right">
                <p class="text-lg font-bold tracking-wide text-indigo-600 uppercase">{{ invoice.type_label }}</p>
                <p class="font-semibold">{{ invoice.number }}</p>
                <p class="text-slate-500">{{ formatDate(invoice.issued_at) }}</p>
                <p class="text-slate-500">Order {{ order.order_number }}</p>
                <p v-if="invoice.credits_invoice" class="text-slate-500">For invoice {{ invoice.credits_invoice }}</p>
                <p v-else class="text-slate-500">{{ invoice.status_label }}</p>
            </div>
        </header>

        <section class="grid grid-cols-2 gap-6 py-4">
            <div>
                <h2 class="mb-1 text-xs font-semibold text-slate-500 uppercase">Bill to</h2>
                <p v-for="line in addressLines(invoice.billing_address)" :key="line">{{ line }}</p>
                <p>{{ invoice.customer_email }}</p>
                <p v-if="order.customer_phone">{{ order.customer_phone }}</p>
            </div>
            <div>
                <h2 class="mb-1 text-xs font-semibold text-slate-500 uppercase">Ship to</h2>
                <p v-for="line in addressLines(order.shipping_address)" :key="line">{{ line }}</p>
            </div>
        </section>

        <table v-if="isCredit" class="w-full border-collapse">
            <thead>
                <tr class="border-y border-slate-300 text-left text-xs text-slate-500 uppercase">
                    <th class="py-2">Item</th>
                    <th class="py-2 text-right">Qty</th>
                    <th class="py-2 text-right">Credited</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(line, index) in invoice.lines ?? []" :key="index" class="border-b border-slate-200">
                    <td class="py-2">
                        {{ line.product_name }}
                        <span v-if="line.variation_label || line.sku" class="block text-xs text-slate-500">{{ [line.variation_label, line.sku].filter(Boolean).join(' · ') }}</span>
                    </td>
                    <td class="py-2 text-right tabular-nums">{{ line.quantity }}</td>
                    <td class="py-2 text-right tabular-nums">{{ money(line.total) }}</td>
                </tr>
            </tbody>
        </table>

        <table v-else class="w-full border-collapse">
            <thead>
                <tr class="border-y border-slate-300 text-left text-xs text-slate-500 uppercase">
                    <th class="py-2">Item</th>
                    <th class="py-2 text-right">Qty</th>
                    <th class="py-2 text-right">Unit price</th>
                    <th class="py-2 text-right">Discount</th>
                    <th class="py-2 text-right">Tax</th>
                    <th class="py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in items" :key="item.id" class="border-b border-slate-200">
                    <td class="py-2">
                        {{ item.product_name }}
                        <span class="block text-xs text-slate-500">{{ [item.variation_label, item.sku ? `SKU ${item.sku}` : null, item.tax_label ? taxName(item) : null].filter(Boolean).join(' · ') }}</span>
                    </td>
                    <td class="py-2 text-right tabular-nums">{{ item.quantity }}</td>
                    <td class="py-2 text-right tabular-nums">{{ money(item.unit_price) }}</td>
                    <td class="py-2 text-right tabular-nums">{{ lineDiscount(item) > 0 ? `−${money(lineDiscount(item))}` : '—' }}</td>
                    <td class="py-2 text-right tabular-nums">{{ money(item.tax_amount) }}</td>
                    <td class="py-2 text-right tabular-nums">{{ money(lineNet(item)) }}</td>
                </tr>
            </tbody>
        </table>

        <dl v-if="isCredit" class="mt-4 ml-auto w-64 space-y-1">
            <div class="flex justify-between border-t border-slate-300 pt-1 text-base font-semibold"><dt>Total credited</dt><dd class="tabular-nums">{{ money(invoice.grand_total) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Of which tax</dt><dd class="tabular-nums">{{ money(invoice.tax_total) }}</dd></div>
        </dl>

        <dl v-else class="mt-4 ml-auto w-72 space-y-1">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd class="tabular-nums">{{ money(invoice.subtotal) }}</dd></div>
            <div v-if="productDiscounts > 0" class="flex justify-between"><dt class="text-slate-500">Product discounts (in prices)</dt><dd class="tabular-nums">−{{ money(productDiscounts) }}</dd></div>
            <div v-if="Number(invoice.discount_total) > 0" class="flex justify-between"><dt class="text-slate-500">Coupon {{ order.coupon_code }}</dt><dd class="tabular-nums">−{{ money(invoice.discount_total) }}</dd></div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Shipping<template v-if="order.shipping_method_name"> ({{ order.shipping_method_name }})</template></dt>
                <dd class="tabular-nums">{{ money(invoice.shipping_total) }}</dd>
            </div>
            <div v-if="Number(order.shipping_tax) > 0" class="flex justify-between"><dt class="text-slate-500">Tax on shipping</dt><dd class="tabular-nums">{{ money(order.shipping_tax) }}</dd></div>
            <div class="flex justify-between">
                <dt class="text-slate-500">{{ order.prices_include_tax ? 'Tax (included in prices)' : 'Tax' }}</dt>
                <dd class="tabular-nums">{{ money(Number(invoice.tax_total) - Number(order.shipping_tax)) }}</dd>
            </div>
            <div class="flex justify-between border-t border-slate-300 pt-1 text-base font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ money(invoice.grand_total) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd class="tabular-nums">{{ money(order.amount_paid) }}</dd></div>
            <div v-if="Number(order.amount_refunded) > 0" class="flex justify-between"><dt class="text-slate-500">Refunded</dt><dd class="tabular-nums">−{{ money(order.amount_refunded) }}</dd></div>
            <div class="flex justify-between font-medium"><dt>Balance due</dt><dd class="tabular-nums">{{ money(order.balance_due) }}</dd></div>
        </dl>

        <section v-if="!isCredit && taxGroups.length" class="mt-6">
            <h2 class="mb-1 text-xs font-semibold text-slate-500 uppercase">Tax breakdown</h2>
            <table class="w-full max-w-md">
                <tbody>
                    <tr v-for="[name, amounts] in taxGroups" :key="name">
                        <td class="py-0.5">{{ name }}</td>
                        <td class="py-0.5 text-right text-slate-500 tabular-nums">Taxable {{ money(amounts.taxable) }}</td>
                        <td class="py-0.5 text-right tabular-nums">Tax {{ money(amounts.tax) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <p v-if="isCredit && invoice.note" class="mt-6 text-slate-600">Note: {{ invoice.note }}</p>
        <p v-if="footer" class="mt-6 border-t border-slate-200 pt-3 text-slate-500">{{ footer }}</p>
    </div>
</template>
