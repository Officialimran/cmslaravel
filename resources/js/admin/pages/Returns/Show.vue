<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime, formatMoney } from '@admin/lib/format';
import { orderStatusColor, returnStatusColor } from '@admin/lib/orders';
import type { ReturnRequest, ReturnStatus } from '@admin/types';

type Action = 'approve' | 'reject' | 'receive' | 'complete' | 'cancel';

const props = defineProps<{
    returnRequest: ReturnRequest;
    transitions: { value: ReturnStatus; label: string }[];
}>();

const { can } = usePermissions();
const entry = computed(() => props.returnRequest);
const money = (value: string | number | null | undefined): string => formatMoney(value, entry.value.currency);
const allowed = computed(() => new Set(props.transitions.map((transition) => transition.value)));
const canUpdate = computed(() => can('returns.update'));
const units = computed(() => (entry.value.items ?? []).reduce((sum, item) => sum + item.quantity, 0));

const ACTIONS: Record<Action, { title: string; button: string; hint: string }> = {
    approve: { title: 'Approve return', button: 'Approve', hint: 'The customer is told the return is approved (and to send the items back, for returns).' },
    reject: { title: 'Reject return', button: 'Reject', hint: 'Tell the customer why. The note is included in the email they receive.' },
    receive: { title: 'Items received', button: 'Mark as received', hint: 'Choose how many units go back into stock. Damaged units can stay out.' },
    complete: { title: 'Complete and refund', button: 'Complete return', hint: '' },
    cancel: { title: 'Cancel return', button: 'Cancel return', hint: 'The items become returnable again.' },
};

const action = ref<Action | null>(null);
const form = useForm({ note: '', amount: '', transaction_id: '', restock: {} as Record<number, number> });

function open(next: Action): void {
    form.clearErrors();
    form.defaults({
        note: '',
        amount: next === 'complete' ? Math.min(Number(entry.value.items_total), Number(entry.value.order?.refundable_amount ?? 0)).toFixed(2) : '',
        transaction_id: '',
        restock: Object.fromEntries((entry.value.items ?? []).map((item) => [item.order_item_id, item.quantity])),
    });
    form.reset();
    action.value = next;
}

function submit(): void {
    if (!action.value) {
        return;
    }

    const current = action.value;

    form.transform((data) => ({
        note: data.note || null,
        ...(current === 'receive' ? { restock: data.restock } : {}),
        ...(current === 'complete' ? { amount: data.amount === '' ? null : data.amount, transaction_id: data.transaction_id || null } : {}),
    })).post(`/admin/returns/${entry.value.id}/${current}`, { preserveScroll: true, onSuccess: () => (action.value = null) });
}

const modalOpen = computed({
    get: () => action.value !== null,
    set: (value: boolean) => {
        if (!value) {
            action.value = null;
        }
    },
});

const errorList = computed(() => Object.entries(form.errors).filter(([key]) => !['note', 'amount', 'transaction_id'].includes(key)).map(([, message]) => message));
</script>

<template>
    <Head :title="`Return ${entry.return_number}`" />
    <PageHeader :title="`Return ${entry.return_number}`" :description="`Requested ${formatDateTime(entry.created_at)}`">
        <template #actions>
            <AppButton variant="secondary" href="/admin/returns">Back</AppButton>
        </template>
    </PageHeader>

    <div class="mb-6 flex flex-wrap items-center gap-2">
        <AppBadge :color="returnStatusColor[entry.status]">{{ entry.status_label }}</AppBadge>
        <span class="text-sm text-slate-500">{{ entry.type_label }} · {{ entry.reason_label }}</span>
        <span v-if="entry.admin" class="text-sm text-slate-500">· Handled by {{ entry.admin }}</span>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <div class="card overflow-hidden">
                <h2 class="border-b border-slate-200 px-5 py-3 font-semibold text-slate-900">Items ({{ units }} {{ units === 1 ? 'unit' : 'units' }})</h2>
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Item</th>
                            <th class="table-th text-right">Returned</th>
                            <th class="table-th text-right">Restocked</th>
                            <th class="table-th text-right">Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in entry.items ?? []" :key="item.id">
                            <td class="table-td">
                                <div class="flex items-center gap-3">
                                    <img v-if="item.image_url" :src="item.image_url" alt="" class="size-10 rounded-md object-cover" />
                                    <div>
                                        <p class="font-medium text-slate-900">{{ item.product_name }}</p>
                                        <p class="text-xs text-slate-500">{{ [item.variation_label, item.sku].filter(Boolean).join(' · ') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="table-td text-right tabular-nums">{{ item.quantity }} of {{ item.ordered_quantity }}</td>
                            <td class="table-td text-right tabular-nums">{{ entry.received_at ? item.restocked_quantity : '—' }}</td>
                            <td class="table-td text-right tabular-nums">{{ money(item.refund_total) }}</td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-slate-50 text-sm">
                        <tr>
                            <td class="table-td font-medium" colspan="3">Paid for these items</td>
                            <td class="table-td text-right font-semibold tabular-nums">{{ money(entry.items_total) }}</td>
                        </tr>
                        <tr v-if="entry.refund_amount !== null">
                            <td class="table-td font-medium" colspan="3">Refunded</td>
                            <td class="table-td text-right font-semibold text-rose-600 tabular-nums">{{ money(entry.refund_amount) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div v-if="entry.customer_note || entry.admin_note" class="card space-y-3 p-5 text-sm">
                <div v-if="entry.customer_note">
                    <h2 class="mb-1 font-semibold text-slate-900">Customer's explanation</h2>
                    <p class="whitespace-pre-line text-slate-700">{{ entry.customer_note }}</p>
                </div>
                <div v-if="entry.admin_note">
                    <h2 class="mb-1 font-semibold text-slate-900">Internal note</h2>
                    <p class="whitespace-pre-line text-slate-700">{{ entry.admin_note }}</p>
                </div>
            </div>

            <div class="card p-5">
                <h2 class="mb-4 font-semibold text-slate-900">History</h2>
                <ol class="space-y-3 border-l border-slate-200 pl-4 text-sm">
                    <li v-for="event in entry.events ?? []" :key="event.id">
                        <p class="font-medium text-slate-900">{{ event.to_status_label }}</p>
                        <p class="text-xs text-slate-500">{{ formatDateTime(event.created_at) }}<template v-if="event.by"> · {{ event.by }}</template></p>
                        <p v-if="event.note" class="mt-0.5 text-slate-600">{{ event.note }}</p>
                    </li>
                </ol>
            </div>
        </div>

        <div class="space-y-6">
            <div v-if="canUpdate && transitions.length" class="card space-y-3 p-5">
                <h2 class="font-semibold text-slate-900">Next step</h2>
                <div class="flex flex-col gap-2">
                    <AppButton v-if="allowed.has('approved')" @click="open('approve')">Approve</AppButton>
                    <AppButton v-if="allowed.has('received') && entry.type === 'return'" @click="open('receive')">Items received</AppButton>
                    <AppButton v-if="allowed.has('completed')" :variant="allowed.has('approved') ? 'secondary' : 'primary'" @click="open('complete')">Complete and refund</AppButton>
                    <AppButton v-if="allowed.has('rejected')" variant="secondary" @click="open('reject')">Reject</AppButton>
                    <AppButton v-if="allowed.has('cancelled')" variant="ghost" class="text-rose-600 hover:text-rose-700" @click="open('cancel')">Cancel return</AppButton>
                </div>
            </div>

            <div v-if="entry.order" class="card space-y-2 p-5 text-sm">
                <h2 class="font-semibold text-slate-900">Order</h2>
                <p>
                    <Link :href="`/admin/orders/${entry.order.id}`" class="font-medium text-indigo-600 hover:underline">{{ entry.order.order_number }}</Link>
                    <AppBadge class="ml-2" :color="orderStatusColor[entry.order.status]">{{ entry.order.status_label }}</AppBadge>
                </p>
                <p class="text-slate-700">{{ entry.order.customer_name }}</p>
                <p class="text-slate-500">{{ entry.order.customer_email }}</p>
                <dl class="space-y-1 border-t border-slate-200 pt-2">
                    <div class="flex justify-between"><dt class="text-slate-500">Order total</dt><dd class="tabular-nums">{{ money(entry.order.grand_total) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Paid</dt><dd class="tabular-nums">{{ money(entry.order.amount_paid) }}</dd></div>
                    <div class="flex justify-between font-medium"><dt>Can still be refunded</dt><dd class="tabular-nums">{{ money(entry.order.refundable_amount) }}</dd></div>
                </dl>
            </div>

            <div v-if="entry.payment || entry.credit_note" class="card space-y-2 p-5 text-sm">
                <h2 class="font-semibold text-slate-900">Refund</h2>
                <p v-if="entry.payment" class="text-slate-700">
                    {{ money(entry.payment.amount) }} · {{ entry.payment.method_name }}
                    <span v-if="entry.payment.transaction_id" class="block text-xs text-slate-500">Ref {{ entry.payment.transaction_id }}</span>
                </p>
                <p v-if="entry.credit_note">
                    Credit note
                    <a :href="`/admin/invoices/${entry.credit_note.id}`" target="_blank" rel="noopener" class="font-medium text-indigo-600 hover:underline">{{ entry.credit_note.number }}</a>
                </p>
            </div>
        </div>
    </div>

    <AppModal v-model:open="modalOpen" :title="action ? ACTIONS[action].title : ''">
        <form v-if="action" class="space-y-4" novalidate @submit.prevent="submit">
            <p v-if="ACTIONS[action].hint" class="text-sm text-slate-600">{{ ACTIONS[action].hint }}</p>

            <ul v-if="action === 'receive'" class="divide-y divide-slate-100 rounded-lg border border-slate-200">
                <li v-for="item in entry.items ?? []" :key="item.id" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-slate-900">{{ item.product_name }}</p>
                        <p class="text-xs text-slate-500">{{ item.quantity }} returned</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-500">
                        Restock
                        <input v-model.number="form.restock[item.order_item_id]" type="number" min="0" :max="item.quantity" class="form-control w-20 text-right" :aria-label="`Units of ${item.product_name} to restock`" />
                    </label>
                </li>
            </ul>

            <template v-if="action === 'complete'">
                <p class="text-sm text-slate-600">
                    The items were paid {{ money(entry.items_total) }}; up to {{ money(entry.order?.refundable_amount) }} can still be refunded on this order. Lower the amount for a
                    partial refund, raise it to include shipping, or enter 0 to close without a refund.
                </p>
                <FormInput v-model="form.amount" type="number" label="Refund amount" :error="form.errors.amount" />
                <FormInput v-model="form.transaction_id" label="Refund reference" :error="form.errors.transaction_id" />
            </template>

            <FormTextarea v-model="form.note" :label="action === 'reject' ? 'Reason (sent to the customer)' : 'Note'" :rows="2" :error="form.errors.note" />
            <p v-for="message in errorList" :key="message" class="text-sm text-rose-600">{{ message }}</p>

            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="action = null">Close</AppButton>
                <AppButton type="submit" :variant="action === 'reject' || action === 'cancel' ? 'danger' : 'primary'" :loading="form.processing">{{ ACTIONS[action].button }}</AppButton>
            </div>
        </form>
    </AppModal>
</template>
