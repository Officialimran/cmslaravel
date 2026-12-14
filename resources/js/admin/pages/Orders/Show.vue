<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime, formatMoney } from '@admin/lib/format';
import { addressLines, invoiceStatusColor, orderStatusColor, paymentStatusColor, returnStatusColor, shipmentStatusColor, transactionStatusColor } from '@admin/lib/orders';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Invoice, Order, OrderStatus, OrderTransition, Payment, ReturnType, Shipment, ShipmentStatus, StockMovement } from '@admin/types';

const props = defineProps<{
    order: Order;
    stockMovements: StockMovement[];
    transitions: OrderTransition[];
    couriers: { value: number; label: string }[];
    paymentMethods: { value: number; label: string }[];
    shipmentStatuses: { value: ShipmentStatus; label: string }[];
    returnable: { order_item_id: number; returnable: number }[];
    returnTypes: { value: ReturnType; label: string }[];
    returnReasons: { value: string; label: string }[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const money = (value: string | null | undefined): string => formatMoney(value, props.order.currency);

const statusForm = useForm({ status: (props.transitions[0]?.value ?? '') as OrderStatus | '', note: '', restock: true });
const noteForm = useForm({ body: '' });

const selectedTransition = computed(() => props.transitions.find((transition) => transition.value === statusForm.status));

watch(
    selectedTransition,
    (transition) => {
        statusForm.restock = transition?.restocks_by_default ?? true;
    },
    { immediate: true },
);

const shipsToBilling = computed(() => addressLines(props.order.billing_address).join('|') === addressLines(props.order.shipping_address).join('|'));

function changeStatus(): void {
    statusForm
        .transform((data) => ({ status: data.status, note: data.note || null, restock: selectedTransition.value?.releases_stock ? data.restock : null }))
        .patch(`/admin/orders/${props.order.id}/status`, {
            preserveScroll: true,
            onSuccess: () => {
                statusForm.reset('note');
                statusForm.status = props.transitions[0]?.value ?? '';
            },
        });
}

function addNote(): void {
    noteForm.post(`/admin/orders/${props.order.id}/notes`, { preserveScroll: true, onSuccess: () => noteForm.reset() });
}

/* Payments ------------------------------------------------------------------------------------ */

const isClosed = computed(() => ['cancelled', 'failed', 'refunded'].includes(props.order.status));
const refundable = computed(() => Math.max(0, Number(props.order.amount_paid) - Number(props.order.amount_refunded)));
const paymentOpen = ref(false);
const refundOpen = ref(false);
const paymentForm = useForm({ amount: '', transaction_id: '', note: '', payment_method_id: null as number | null });
const refundForm = useForm({ amount: '', transaction_id: '', note: '' });

function openPayment(): void {
    paymentForm.clearErrors();
    paymentForm.defaults({ amount: props.order.balance_due, transaction_id: '', note: '', payment_method_id: null });
    paymentForm.reset();
    paymentOpen.value = true;
}

function openRefund(): void {
    refundForm.clearErrors();
    refundForm.defaults({ amount: refundable.value.toFixed(2), transaction_id: '', note: '' });
    refundForm.reset();
    refundOpen.value = true;
}

function recordPayment(): void {
    paymentForm.post(`/admin/orders/${props.order.id}/payments`, { preserveScroll: true, onSuccess: () => (paymentOpen.value = false) });
}

function recordRefund(): void {
    refundForm.post(`/admin/orders/${props.order.id}/refunds`, { preserveScroll: true, onSuccess: () => (refundOpen.value = false) });
}

async function reviewPayment(payment: Payment, action: 'confirm' | 'reject'): Promise<void> {
    const confirmed = await confirm.ask({
        title: action === 'confirm' ? 'Confirm payment' : 'Reject payment',
        message:
            action === 'confirm'
                ? `Confirm that ${money(payment.amount)} (reference ${payment.transaction_id ?? '—'}) has arrived?`
                : `Reject the payment with reference ${payment.transaction_id ?? '—'}? Use this when the money never arrived.`,
        confirmLabel: action === 'confirm' ? 'Confirm' : 'Reject',
    });

    if (confirmed) {
        router.post(`/admin/payments/${payment.id}/${action}`, {}, { preserveScroll: true });
    }
}

/* Shipments ----------------------------------------------------------------------------------- */

const shipmentOpen = ref(false);
const editingShipment = ref<Shipment | null>(null);
const shipmentForm = useForm({ courier_id: null as number | null, courier_name: '', tracking_number: '', cost: '', note: '', status: 'pending' as ShipmentStatus });
const trackOpen = ref(false);
const trackingShipment = ref<Shipment | null>(null);
const trackForm = useForm({ status: 'in_transit' as ShipmentStatus, location: '', note: '' });

function openShipment(shipment: Shipment | null): void {
    editingShipment.value = shipment;
    shipmentForm.clearErrors();
    shipmentForm.defaults({
        courier_id: shipment?.courier_id ?? null,
        courier_name: shipment && !shipment.courier_id ? (shipment.courier_name ?? '') : '',
        tracking_number: shipment?.tracking_number ?? '',
        cost: shipment?.cost ?? '',
        note: shipment?.note ?? '',
        status: 'pending',
    });
    shipmentForm.reset();
    shipmentOpen.value = true;
}

function saveShipment(): void {
    const options = { preserveScroll: true, onSuccess: () => (shipmentOpen.value = false) };

    if (editingShipment.value) {
        shipmentForm.put(`/admin/shipments/${editingShipment.value.id}`, options);
    } else {
        shipmentForm.post(`/admin/orders/${props.order.id}/shipments`, options);
    }
}

function openTracking(shipment: Shipment): void {
    trackingShipment.value = shipment;
    trackForm.clearErrors();
    trackForm.defaults({ status: shipment.status === 'pending' ? 'in_transit' : shipment.status === 'in_transit' ? 'out_for_delivery' : 'delivered', location: '', note: '' });
    trackForm.reset();
    trackOpen.value = true;
}

function saveTracking(): void {
    trackForm.post(`/admin/shipments/${trackingShipment.value?.id}/events`, { preserveScroll: true, onSuccess: () => (trackOpen.value = false) });
}

/* Invoices ------------------------------------------------------------------------------------ */

const currentInvoice = computed(() => (props.order.invoices ?? []).find((invoice) => invoice.type === 'invoice' && invoice.status !== 'void'));

function issueInvoice(): void {
    router.post(`/admin/orders/${props.order.id}/invoices`, {}, { preserveScroll: true });
}

async function voidInvoice(invoice: Invoice): Promise<void> {
    const confirmed = await confirm.ask({
        title: 'Void invoice',
        message: `Void invoice ${invoice.number}? It stays on record marked as void, and a new invoice can be issued afterwards.`,
        confirmLabel: 'Void invoice',
    });

    if (confirmed) {
        router.post(`/admin/invoices/${invoice.id}/void`, {}, { preserveScroll: true });
    }
}

/* Returns ------------------------------------------------------------------------------------- */

const returnableUnits = computed(() => Object.fromEntries(props.returnable.map((row) => [row.order_item_id, row.returnable])) as Record<number, number>);
const canOpenReturn = computed(() => ['shipped', 'delivered'].includes(props.order.status) && props.returnable.some((row) => row.returnable > 0));
const returnOpen = ref(false);
const returnQuantities = ref<Record<number, number>>({});
const returnForm = useForm({
    type: 'return' as ReturnType,
    reason: props.returnReasons[0]?.value ?? '',
    customer_note: '',
    admin_note: '',
    items: [] as { order_item_id: number; quantity: number }[],
});

function openReturn(): void {
    returnForm.clearErrors();
    returnForm.reset();
    returnQuantities.value = Object.fromEntries(props.returnable.map((row) => [row.order_item_id, 0]));
    returnOpen.value = true;
}

function createReturn(): void {
    returnForm
        .transform((data) => ({
            ...data,
            items: Object.entries(returnQuantities.value)
                .filter(([, quantity]) => Number(quantity) > 0)
                .map(([id, quantity]) => ({ order_item_id: Number(id), quantity: Number(quantity) })),
        }))
        .post(`/admin/orders/${props.order.id}/returns`, { onSuccess: () => (returnOpen.value = false) });
}

async function removeShipment(shipment: Shipment): Promise<void> {
    if (await confirm.ask({ title: 'Delete shipment', message: 'Delete this shipment? Only parcels that have not left yet can be deleted.', confirmLabel: 'Delete' })) {
        router.delete(`/admin/shipments/${shipment.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="`Order ${order.order_number}`" />
    <PageHeader :title="`Order ${order.order_number}`" :description="`Placed ${formatDateTime(order.placed_at)}`">
        <template #actions>
            <AppButton variant="secondary" href="/admin/orders">Back</AppButton>
            <a :href="`/admin/orders/${order.id}/print`" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm ring-1 ring-slate-300 hover:bg-slate-50">
                Print
            </a>
        </template>
    </PageHeader>

    <div class="mb-6 flex flex-wrap items-center gap-2">
        <AppBadge :color="orderStatusColor[order.status]">{{ order.status_label }}</AppBadge>
        <AppBadge :color="paymentStatusColor[order.payment_status]">Payment: {{ order.payment_status_label }}</AppBadge>
        <span class="text-sm text-slate-500">{{ order.payment_method_label }}</span>
        <span v-if="order.shipping_method_name" class="text-sm text-slate-500">· {{ order.shipping_method_name }}</span>
        <span v-if="order.stock_released_at" class="text-sm text-slate-500">· Stock returned {{ formatDateTime(order.stock_released_at) }}</span>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <!-- Items -->
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="table-th">Item</th>
                                <th class="table-th text-right">Price</th>
                                <th class="table-th text-right">Qty</th>
                                <th class="table-th text-right">Total</th>
                                <th class="table-th text-right">Cost</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in order.items ?? []" :key="item.id" class="align-top">
                                <td class="table-td">
                                    <div class="flex gap-3">
                                        <img v-if="item.image_url" :src="item.image_url" alt="" class="size-10 shrink-0 rounded-md object-cover" />
                                        <div v-else class="size-10 shrink-0 rounded-md bg-slate-100" aria-hidden="true" />
                                        <div class="min-w-0">
                                            <Link v-if="item.product_id" :href="`/admin/products/${item.product_id}/edit`" class="font-medium text-slate-900 hover:text-indigo-600">{{ item.product_name }}</Link>
                                            <p v-else class="font-medium text-slate-900">{{ item.product_name }}</p>
                                            <p class="flex items-center gap-1.5 text-xs text-slate-500">
                                                <span v-if="item.color_code" class="size-2.5 rounded-full border border-slate-300" :style="{ backgroundColor: item.color_code }" />
                                                <span v-if="item.variation_label">{{ item.variation_label }} ·</span>
                                                {{ item.sku ?? 'No SKU' }}
                                            </p>
                                            <p v-if="item.backordered_quantity" class="text-xs font-medium text-amber-600">{{ item.backordered_quantity }} on backorder</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="table-td text-right whitespace-nowrap tabular-nums">
                                    <template v-if="Number(item.discount_amount) > 0">
                                        <span class="block text-xs text-slate-400 line-through">{{ money(item.regular_price) }}</span>
                                        <span class="block">{{ money(item.unit_price) }}</span>
                                        <span class="block text-xs text-emerald-600">
                                            −{{ money(item.discount_amount) }}<template v-if="item.discount_type === 'percentage'"> ({{ Number(item.discount_value) }}%)</template>
                                        </span>
                                    </template>
                                    <template v-else>{{ money(item.unit_price) }}</template>
                                </td>
                                <td class="table-td text-right tabular-nums">{{ item.quantity }}</td>
                                <td class="table-td text-right font-medium whitespace-nowrap tabular-nums">{{ money(item.line_total) }}</td>
                                <td class="table-td text-right whitespace-nowrap text-slate-500 tabular-nums">{{ item.cost_price ? money(item.cost_price) : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <dl class="space-y-1.5 border-t border-slate-200 p-5 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal ({{ order.items_count }} items)</dt>
                        <dd class="tabular-nums">{{ money(order.subtotal) }}</dd>
                    </div>
                    <div v-if="Number(order.discount_total) > 0" class="flex justify-between text-emerald-700">
                        <dt>Product discounts (included above)</dt>
                        <dd class="tabular-nums">−{{ money(order.discount_total) }}</dd>
                    </div>
                    <div v-if="Number(order.coupon_discount) > 0" class="flex justify-between text-emerald-700">
                        <dt>Coupon {{ order.coupon_code }}</dt>
                        <dd class="tabular-nums">−{{ money(order.coupon_discount) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Shipping<template v-if="order.shipping_method_name"> · {{ order.shipping_method_name }}</template></dt>
                        <dd class="tabular-nums">{{ money(order.shipping_total) }}</dd>
                    </div>
                    <div v-if="Number(order.shipping_tax) > 0" class="flex justify-between">
                        <dt class="text-slate-500">Tax on shipping</dt>
                        <dd class="tabular-nums">{{ money(order.shipping_tax) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">{{ order.prices_include_tax ? 'Tax (included in prices)' : 'Tax' }}</dt>
                        <dd class="tabular-nums">{{ money(order.tax_total) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-semibold text-slate-900">
                        <dt>Total</dt>
                        <dd class="tabular-nums">{{ money(order.grand_total) }}</dd>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <dt>Paid</dt>
                        <dd class="tabular-nums">{{ money(order.amount_paid) }}</dd>
                    </div>
                    <div v-if="Number(order.amount_refunded) > 0" class="flex justify-between text-slate-600">
                        <dt>Refunded</dt>
                        <dd class="tabular-nums">−{{ money(order.amount_refunded) }}</dd>
                    </div>
                    <div class="flex justify-between font-medium" :class="Number(order.balance_due) > 0 ? 'text-amber-700' : 'text-emerald-700'">
                        <dt>Balance due</dt>
                        <dd class="tabular-nums">{{ money(order.balance_due) }}</dd>
                    </div>
                    <div class="flex justify-between pt-2 text-xs text-slate-500">
                        <dt>Cost of goods · gross profit</dt>
                        <dd class="tabular-nums">{{ money(order.cost_total) }} · {{ money(order.gross_profit) }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Payments -->
            <div class="card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
                    <h2 class="font-semibold text-slate-900">Payments</h2>
                    <div class="flex gap-2">
                        <AppButton v-if="can('payments.create') && !isClosed && Number(order.balance_due) > 0" size="sm" icon="plus" @click="openPayment">Record payment</AppButton>
                        <AppButton v-if="can('payments.refund') && refundable > 0" size="sm" variant="secondary" @click="openRefund">Refund</AppButton>
                    </div>
                </div>
                <table v-if="(order.payments ?? []).length" class="min-w-full divide-y divide-slate-200 text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="payment in order.payments" :key="payment.id" class="align-top">
                            <td class="table-td">
                                <p class="font-medium text-slate-900">{{ payment.type_label }} · {{ payment.method_name }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ payment.transaction_id ? `Ref ${payment.transaction_id}` : 'No reference' }} · {{ formatDateTime(payment.created_at) }}
                                    <template v-if="payment.admin"> · {{ payment.admin }}</template>
                                </p>
                                <p v-if="payment.note" class="mt-1 text-xs text-slate-600">{{ payment.note }}</p>
                            </td>
                            <td class="table-td"><AppBadge :color="transactionStatusColor[payment.status]">{{ payment.status_label }}</AppBadge></td>
                            <td class="table-td text-right font-medium whitespace-nowrap tabular-nums" :class="payment.type === 'refund' ? 'text-rose-600' : 'text-slate-900'">
                                {{ payment.type === 'refund' ? '−' : '' }}{{ money(payment.amount) }}
                            </td>
                            <td class="table-td text-right whitespace-nowrap">
                                <template v-if="payment.status === 'pending' && can('payments.create')">
                                    <AppButton size="sm" variant="ghost" @click="reviewPayment(payment, 'confirm')">Confirm</AppButton>
                                    <AppButton size="sm" variant="ghost" class="text-rose-600 hover:text-rose-700" @click="reviewPayment(payment, 'reject')">Reject</AppButton>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="px-5 py-4 text-sm text-slate-500">No payments recorded yet.</p>
            </div>

            <!-- Shipments -->
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
                    <h2 class="font-semibold text-slate-900">Shipments</h2>
                    <AppButton v-if="can('shipments.create') && !isClosed" size="sm" icon="plus" @click="openShipment(null)">Create shipment</AppButton>
                </div>
                <ul v-if="(order.shipments ?? []).length" class="divide-y divide-slate-100">
                    <li v-for="shipment in order.shipments" :key="shipment.id" class="space-y-3 p-5 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="flex items-center gap-2 font-medium text-slate-900">
                                    {{ shipment.courier_name ?? 'Courier' }}
                                    <AppBadge :color="shipmentStatusColor[shipment.status]">{{ shipment.status_label }}</AppBadge>
                                </p>
                                <p class="text-xs text-slate-500">
                                    Tracking:
                                    <a v-if="shipment.tracking_url" :href="shipment.tracking_url" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">{{ shipment.tracking_number }}</a>
                                    <template v-else>{{ shipment.tracking_number ?? '—' }}</template>
                                    <template v-if="shipment.cost"> · Cost {{ money(shipment.cost) }}</template>
                                </p>
                                <p v-if="shipment.note" class="mt-1 text-xs text-slate-600">{{ shipment.note }}</p>
                            </div>
                            <div class="flex gap-1">
                                <AppButton v-if="can('shipments.update') && shipment.status !== 'delivered'" size="sm" variant="secondary" @click="openTracking(shipment)">Update tracking</AppButton>
                                <AppButton v-if="can('shipments.update')" size="sm" variant="ghost" icon="pencil" @click="openShipment(shipment)">Edit</AppButton>
                                <AppButton
                                    v-if="can('shipments.delete') && shipment.status === 'pending'"
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="removeShipment(shipment)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </div>
                        <ol class="space-y-1 border-l border-slate-200 pl-4">
                            <li v-for="event in [...(shipment.events ?? [])].reverse()" :key="event.id" class="text-xs text-slate-600">
                                <span class="font-medium text-slate-800">{{ event.status_label }}</span>
                                <template v-if="event.location"> · {{ event.location }}</template>
                                · {{ formatDateTime(event.created_at) }}
                                <span v-if="event.note" class="block text-slate-500">{{ event.note }}</span>
                            </li>
                        </ol>
                    </li>
                </ul>
                <p v-else class="px-5 py-4 text-sm text-slate-500">Not shipped yet. Creating a shipment and marking it in transit moves the order to Shipped.</p>
            </div>

            <!-- Invoices -->
            <div v-if="can('invoices.view')" class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
                    <h2 class="font-semibold text-slate-900">Invoices</h2>
                    <AppButton v-if="can('invoices.create') && !currentInvoice" size="sm" icon="plus" @click="issueInvoice">Issue invoice</AppButton>
                </div>
                <table v-if="(order.invoices ?? []).length" class="min-w-full divide-y divide-slate-200 text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="invoice in order.invoices" :key="invoice.id">
                            <td class="table-td">
                                <a :href="`/admin/invoices/${invoice.id}`" target="_blank" rel="noopener" class="font-medium text-indigo-600 hover:underline">{{ invoice.number }}</a>
                                <p class="text-xs text-slate-500">{{ invoice.type_label }} · {{ formatDateTime(invoice.issued_at) }}</p>
                            </td>
                            <td class="table-td"><AppBadge :color="invoiceStatusColor[invoice.status]">{{ invoice.status_label }}</AppBadge></td>
                            <td class="table-td text-right font-medium whitespace-nowrap tabular-nums" :class="invoice.type === 'credit_note' ? 'text-rose-600' : 'text-slate-900'">
                                {{ invoice.type === 'credit_note' ? '−' : '' }}{{ money(invoice.grand_total) }}
                            </td>
                            <td class="table-td text-right whitespace-nowrap">
                                <a :href="`/admin/invoices/${invoice.id}/pdf`" class="rounded-md px-2 py-1 text-sm text-slate-600 hover:bg-slate-100">PDF</a>
                                <AppButton
                                    v-if="can('invoices.create') && invoice.type === 'invoice' && invoice.status !== 'void' && refundable === 0"
                                    size="sm"
                                    variant="ghost"
                                    class="text-rose-600 hover:text-rose-700"
                                    @click="voidInvoice(invoice)"
                                >
                                    Void
                                </AppButton>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="px-5 py-4 text-sm text-slate-500">No invoice yet. Refunds of invoiced orders produce credit notes automatically.</p>
            </div>

            <!-- Returns -->
            <div v-if="can('returns.view')" class="card overflow-hidden">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
                    <h2 class="font-semibold text-slate-900">Returns</h2>
                    <AppButton v-if="can('returns.create') && canOpenReturn" size="sm" icon="plus" @click="openReturn">Create return</AppButton>
                </div>
                <table v-if="(order.returns ?? []).length" class="min-w-full divide-y divide-slate-200 text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="entry in order.returns" :key="entry.id">
                            <td class="table-td">
                                <Link :href="`/admin/returns/${entry.id}`" class="font-medium text-indigo-600 hover:underline">{{ entry.return_number }}</Link>
                                <p class="text-xs text-slate-500">{{ entry.type_label }} · {{ entry.reason_label }} · {{ formatDateTime(entry.created_at) }}</p>
                            </td>
                            <td class="table-td"><AppBadge :color="returnStatusColor[entry.status]">{{ entry.status_label }}</AppBadge></td>
                            <td class="table-td text-right whitespace-nowrap tabular-nums">
                                {{ money(entry.items_total) }}
                                <span v-if="entry.refund_amount !== null" class="block text-xs text-rose-600">Refunded {{ money(entry.refund_amount) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="px-5 py-4 text-sm text-slate-500">No returns. Shipped and delivered orders can be returned.</p>
            </div>

            <!-- Status history -->
            <div class="card p-5">
                <h2 class="mb-4 font-semibold text-slate-900">Status history</h2>
                <ol class="relative space-y-4 border-l border-slate-200 pl-5">
                    <li v-for="entry in [...(order.status_history ?? [])].reverse()" :key="entry.id" class="relative">
                        <span class="absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-white" :class="entry.to_status === order.status ? 'bg-indigo-500' : 'bg-slate-300'" />
                        <div class="flex flex-wrap items-center gap-2">
                            <AppBadge :color="orderStatusColor[entry.to_status]">{{ entry.to_label }}</AppBadge>
                            <span class="text-xs text-slate-500">{{ formatDateTime(entry.created_at) }} · {{ entry.by }}</span>
                        </div>
                        <p v-if="entry.note" class="mt-1 text-sm text-slate-600">{{ entry.note }}</p>
                    </li>
                </ol>
            </div>

            <!-- Stock -->
            <div v-if="stockMovements.length" class="card overflow-hidden">
                <h2 class="border-b border-slate-200 px-5 py-3 font-semibold text-slate-900">Stock movements</h2>
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="movement in stockMovements" :key="movement.id">
                            <td class="table-td">
                                {{ movement.product_name }}<span v-if="movement.variation_label" class="text-slate-500"> · {{ movement.variation_label }}</span>
                            </td>
                            <td class="table-td text-slate-500">{{ movement.warehouse?.name }}</td>
                            <td class="table-td text-slate-500">{{ movement.type_label }}</td>
                            <td class="table-td text-right font-medium tabular-nums" :class="movement.quantity < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                {{ movement.quantity > 0 ? '+' : '' }}{{ movement.quantity }}
                            </td>
                            <td class="table-td text-right whitespace-nowrap text-slate-500">{{ formatDateTime(movement.created_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <!-- Change status -->
            <form v-if="can('orders.update') && transitions.length" class="card space-y-3 p-5" @submit.prevent="changeStatus">
                <h2 class="font-semibold text-slate-900">Update status</h2>
                <FormSelect v-model="statusForm.status" label="New status" :options="transitions.map((t) => ({ value: t.value, label: t.label }))" :error="statusForm.errors.status" />
                <FormCheckbox
                    v-if="selectedTransition?.releases_stock"
                    v-model="statusForm.restock"
                    label="Return items to stock"
                    description="Puts the units back into the warehouses they were taken from."
                />
                <FormTextarea v-model="statusForm.note" label="Note (optional)" :rows="2" :error="statusForm.errors.note" />
                <AppButton type="submit" class="w-full" :loading="statusForm.processing" :disabled="!statusForm.status">Update status</AppButton>
            </form>
            <div v-else-if="!transitions.length" class="card p-5 text-sm text-slate-500">This order is {{ order.status_label.toLowerCase() }} and its status can no longer change.</div>

            <!-- Customer -->
            <div class="card space-y-4 p-5 text-sm">
                <div>
                    <h2 class="mb-1 font-semibold text-slate-900">Customer</h2>
                    <Link v-if="order.customer" :href="`/admin/customers/${order.customer.id}`" class="font-medium text-indigo-600 hover:underline">{{ order.customer_name }}</Link>
                    <p v-else class="font-medium text-slate-900">{{ order.customer_name }} <AppBadge color="gray">Guest</AppBadge></p>
                    <p class="text-slate-600">{{ order.customer_email }}</p>
                    <p v-if="order.customer_phone" class="text-slate-600">{{ order.customer_phone }}</p>
                </div>
                <div>
                    <h3 class="mb-1 text-xs font-medium text-slate-500 uppercase">Billing address</h3>
                    <p v-for="line in addressLines(order.billing_address)" :key="line" class="text-slate-700">{{ line }}</p>
                    <p v-if="order.billing_address.phone" class="text-slate-500">{{ order.billing_address.phone }}</p>
                </div>
                <div>
                    <h3 class="mb-1 text-xs font-medium text-slate-500 uppercase">Shipping address</h3>
                    <p v-if="shipsToBilling" class="text-slate-500">Same as billing</p>
                    <template v-else>
                        <p v-for="line in addressLines(order.shipping_address)" :key="line" class="text-slate-700">{{ line }}</p>
                        <p v-if="order.shipping_address.phone" class="text-slate-500">{{ order.shipping_address.phone }}</p>
                    </template>
                </div>
                <div v-if="order.customer_note">
                    <h3 class="mb-1 text-xs font-medium text-slate-500 uppercase">Customer note</h3>
                    <p class="rounded-md bg-amber-50 p-2 whitespace-pre-line text-amber-900">{{ order.customer_note }}</p>
                </div>
                <p v-if="order.ip_address" class="text-xs text-slate-400">Placed from {{ order.ip_address }}</p>
            </div>

            <!-- Internal notes -->
            <div class="card space-y-3 p-5">
                <h2 class="font-semibold text-slate-900">Internal notes</h2>
                <p class="text-xs text-slate-500">Only visible to admins.</p>
                <form v-if="can('orders.update')" class="space-y-2" @submit.prevent="addNote">
                    <FormTextarea v-model="noteForm.body" :rows="2" placeholder="Add a note…" :error="noteForm.errors.body" />
                    <AppButton type="submit" size="sm" :loading="noteForm.processing" :disabled="!noteForm.body.trim()">Add note</AppButton>
                </form>
                <ul class="space-y-3">
                    <li v-for="note in order.notes ?? []" :key="note.id" class="rounded-lg bg-slate-50 p-3 text-sm">
                        <p class="whitespace-pre-line text-slate-800">{{ note.body }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ note.admin ?? 'Admin' }} · {{ formatDateTime(note.created_at) }}</p>
                    </li>
                    <li v-if="!(order.notes ?? []).length" class="text-sm text-slate-400">No notes yet.</li>
                </ul>
            </div>
        </div>
    </div>

    <AppModal v-model:open="paymentOpen" title="Record payment">
        <form class="space-y-4" novalidate @submit.prevent="recordPayment">
            <p class="text-sm text-slate-600">Balance due: {{ money(order.balance_due) }}</p>
            <FormInput v-model="paymentForm.amount" type="number" label="Amount received" :error="paymentForm.errors.amount" required />
            <FormSelect v-model="paymentForm.payment_method_id" label="Paid with" :options="paymentMethods" :placeholder="`${order.payment_method_label} (order's method)`" :error="paymentForm.errors.payment_method_id" />
            <FormInput v-model="paymentForm.transaction_id" label="Transaction ID / reference" :error="paymentForm.errors.transaction_id" />
            <FormTextarea v-model="paymentForm.note" label="Note" :rows="2" :error="paymentForm.errors.note" />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="paymentOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="paymentForm.processing">Record payment</AppButton>
            </div>
        </form>
    </AppModal>

    <AppModal v-model:open="refundOpen" title="Refund">
        <form class="space-y-4" novalidate @submit.prevent="recordRefund">
            <p class="text-sm text-slate-600">Up to {{ money(refundable.toFixed(2)) }} can be refunded. Offline payments are refunded by hand; this records it.</p>
            <FormInput v-model="refundForm.amount" type="number" label="Refund amount" :error="refundForm.errors.amount" required />
            <FormInput v-model="refundForm.transaction_id" label="Refund reference" :error="refundForm.errors.transaction_id" />
            <FormTextarea v-model="refundForm.note" label="Reason" :rows="2" :error="refundForm.errors.note" />
            <p class="text-xs text-slate-500">When items come back, create a return instead: it restocks them and records the refund in one go.</p>
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="refundOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="refundForm.processing">Record refund</AppButton>
            </div>
        </form>
    </AppModal>

    <AppModal v-model:open="shipmentOpen" :title="editingShipment ? 'Edit shipment' : 'Create shipment'">
        <form class="space-y-4" novalidate @submit.prevent="saveShipment">
            <FormSelect v-model="shipmentForm.courier_id" label="Courier" :options="couriers" placeholder="Other courier…" :error="shipmentForm.errors.courier_id" />
            <FormInput v-if="!shipmentForm.courier_id" v-model="shipmentForm.courier_name" label="Courier name" :error="shipmentForm.errors.courier_name" />
            <FormInput v-model="shipmentForm.tracking_number" label="Tracking number" :error="shipmentForm.errors.tracking_number" />
            <FormInput v-model="shipmentForm.cost" type="number" label="Courier charge (what we pay)" :error="shipmentForm.errors.cost" />
            <FormSelect v-if="!editingShipment" v-model="shipmentForm.status" label="Status" :options="shipmentStatuses" :error="shipmentForm.errors.status" />
            <FormTextarea v-model="shipmentForm.note" label="Note" :rows="2" :error="shipmentForm.errors.note" />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="shipmentOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="shipmentForm.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>

    <AppModal v-model:open="trackOpen" title="Update tracking">
        <form class="space-y-4" novalidate @submit.prevent="saveTracking">
            <FormSelect v-model="trackForm.status" label="Status" :options="shipmentStatuses" :error="trackForm.errors.status" />
            <FormInput v-model="trackForm.location" label="Location" placeholder="e.g. Dhaka sorting hub" :error="trackForm.errors.location" />
            <FormTextarea v-model="trackForm.note" label="Note" :rows="2" :error="trackForm.errors.note" />
            <p class="text-xs text-slate-500">In transit moves the order to Shipped; Delivered (for every parcel) moves it to Delivered.</p>
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="trackOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="trackForm.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>

    <AppModal v-model:open="returnOpen" title="Create return" size="lg">
        <form class="space-y-4" novalidate @submit.prevent="createReturn">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormSelect v-model="returnForm.type" label="Type" :options="returnTypes" :error="returnForm.errors.type" />
                <FormSelect v-model="returnForm.reason" label="Reason" :options="returnReasons" :error="returnForm.errors.reason" />
            </div>
            <div>
                <p class="mb-2 text-sm font-medium text-slate-700">Units to return</p>
                <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200">
                    <li v-for="item in order.items ?? []" :key="item.id" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ item.product_name }}</p>
                            <p class="text-xs text-slate-500">
                                {{ item.variation_label ? `${item.variation_label} · ` : '' }}{{ returnableUnits[item.id] ?? 0 }} of {{ item.quantity }} returnable
                            </p>
                        </div>
                        <input
                            v-model.number="returnQuantities[item.id]"
                            type="number"
                            min="0"
                            :max="returnableUnits[item.id] ?? 0"
                            :disabled="(returnableUnits[item.id] ?? 0) === 0"
                            class="form-control w-24 text-right"
                            :aria-label="`Units of ${item.product_name} to return`"
                        />
                    </li>
                </ul>
                <p v-if="returnForm.errors.items" class="mt-1 text-sm text-rose-600">{{ returnForm.errors.items }}</p>
                <p v-for="(message, key) in returnForm.errors" v-show="String(key).startsWith('items.')" :key="key" class="mt-1 text-sm text-rose-600">{{ message }}</p>
            </div>
            <FormTextarea v-model="returnForm.customer_note" label="Customer's explanation" :rows="2" :error="returnForm.errors.customer_note" />
            <FormTextarea v-model="returnForm.admin_note" label="Internal note" :rows="2" :error="returnForm.errors.admin_note" />
            <p class="text-xs text-slate-500">The return starts approved. What each unit is worth is worked out from the prices the customer paid.</p>
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="returnOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="returnForm.processing">Create return</AppButton>
            </div>
        </form>
    </AppModal>
</template>
