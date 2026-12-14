<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { formatDateTime, formatMoney } from '@admin/lib/format';
import { addressLines } from '@admin/lib/orders';
import type { Order } from '@admin/types';

/** Printable order sheet (opens in a new tab without the admin layout). */
const props = defineProps<{ order: Order; store: { name: string } }>();

const money = (value: string | null | undefined): string => formatMoney(value, props.order.currency);

function printPage(): void {
    window.print();
}

onMounted(() => window.setTimeout(printPage, 300));
</script>

<template>
    <Head :title="`Order ${order.order_number}`" />
    <div class="mx-auto max-w-3xl bg-white p-8 text-sm text-slate-800 print:p-0">
        <div class="mb-6 flex justify-end gap-2 print:hidden">
            <button type="button" class="rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-500" @click="printPage">Print</button>
        </div>

        <header class="flex items-start justify-between border-b border-slate-300 pb-4">
            <div>
                <p class="text-xl font-bold text-slate-900">{{ store.name }}</p>
                <p class="text-slate-500">Order summary</p>
            </div>
            <div class="text-right">
                <p class="text-lg font-semibold">{{ order.order_number }}</p>
                <p class="text-slate-500">{{ formatDateTime(order.placed_at) }}</p>
                <p class="text-slate-500">{{ order.status_label }} · {{ order.payment_method_label }}</p>
            </div>
        </header>

        <section class="grid grid-cols-2 gap-6 py-4">
            <div>
                <h2 class="mb-1 text-xs font-semibold text-slate-500 uppercase">Bill to</h2>
                <p v-for="line in addressLines(order.billing_address)" :key="line">{{ line }}</p>
                <p>{{ order.customer_email }}</p>
                <p v-if="order.customer_phone">{{ order.customer_phone }}</p>
            </div>
            <div>
                <h2 class="mb-1 text-xs font-semibold text-slate-500 uppercase">Ship to</h2>
                <p v-for="line in addressLines(order.shipping_address)" :key="line">{{ line }}</p>
                <p v-if="order.shipping_address.phone">{{ order.shipping_address.phone }}</p>
            </div>
        </section>

        <table class="w-full border-collapse">
            <thead>
                <tr class="border-y border-slate-300 text-left text-xs text-slate-500 uppercase">
                    <th class="py-2">Item</th>
                    <th class="py-2">SKU</th>
                    <th class="py-2 text-right">Price</th>
                    <th class="py-2 text-right">Qty</th>
                    <th class="py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in order.items ?? []" :key="item.id" class="border-b border-slate-200">
                    <td class="py-2">
                        {{ item.product_name }}
                        <span v-if="item.variation_label" class="block text-xs text-slate-500">{{ item.variation_label }}</span>
                    </td>
                    <td class="py-2 text-slate-500">{{ item.sku ?? '—' }}</td>
                    <td class="py-2 text-right tabular-nums">
                        {{ money(item.unit_price) }}
                        <span v-if="Number(item.discount_amount) > 0" class="block text-xs text-slate-400 line-through">{{ money(item.regular_price) }}</span>
                    </td>
                    <td class="py-2 text-right tabular-nums">{{ item.quantity }}</td>
                    <td class="py-2 text-right tabular-nums">{{ money(item.line_total) }}</td>
                </tr>
            </tbody>
        </table>

        <dl class="ml-auto mt-4 w-64 space-y-1">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd class="tabular-nums">{{ money(order.subtotal) }}</dd></div>
            <div v-if="Number(order.coupon_discount) > 0" class="flex justify-between"><dt class="text-slate-500">Coupon {{ order.coupon_code }}</dt><dd class="tabular-nums">−{{ money(order.coupon_discount) }}</dd></div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Shipping<template v-if="order.shipping_method_name"> ({{ order.shipping_method_name }})</template></dt>
                <dd class="tabular-nums">{{ money(order.shipping_total) }}</dd>
            </div>
            <div v-if="Number(order.shipping_tax) > 0" class="flex justify-between"><dt class="text-slate-500">Tax on shipping</dt><dd class="tabular-nums">{{ money(order.shipping_tax) }}</dd></div>
            <div class="flex justify-between">
                <dt class="text-slate-500">{{ order.prices_include_tax ? 'Tax (included)' : 'Tax' }}</dt>
                <dd class="tabular-nums">{{ money(order.tax_total) }}</dd>
            </div>
            <div class="flex justify-between border-t border-slate-300 pt-1 text-base font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ money(order.grand_total) }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd class="tabular-nums">{{ money(order.amount_paid) }}</dd></div>
            <div v-if="Number(order.amount_refunded) > 0" class="flex justify-between"><dt class="text-slate-500">Refunded</dt><dd class="tabular-nums">−{{ money(order.amount_refunded) }}</dd></div>
            <div class="flex justify-between font-medium"><dt>Balance due</dt><dd class="tabular-nums">{{ money(order.balance_due) }}</dd></div>
        </dl>

        <p v-if="order.customer_note" class="mt-6 border-t border-slate-200 pt-3"><span class="font-semibold">Customer note:</span> {{ order.customer_note }}</p>
    </div>
</template>
