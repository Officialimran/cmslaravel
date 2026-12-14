<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate, formatDateTime, formatMoney, titleCase } from '@admin/lib/format';
import { addressLines, orderStatusColor } from '@admin/lib/orders';
import { useConfirmStore } from '@admin/stores/confirm';
import type { AddressType, Customer, CustomerActivityEntry, CustomerAddress, CustomerStats, InternalNote, Order } from '@admin/types';

const props = defineProps<{
    customer: Customer;
    stats: CustomerStats;
    addresses: CustomerAddress[];
    orders: Order[];
    notes: InternalNote[];
    activities: CustomerActivityEntry[];
    currency: string;
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const money = (value: string | null | undefined): string => formatMoney(value, props.currency);
const base = `/admin/customers/${props.customer.id}`;

const statusColors = { active: 'green', inactive: 'gray', banned: 'red' } as const;
const statusColor = computed(() => statusColors[props.customer.status]);

/* --- Addresses ---------------------------------------------------------------------------- */

const addressOpen = ref(false);
const editingAddress = ref<CustomerAddress | null>(null);
const addressForm = useForm({
    type: 'shipping' as AddressType,
    label: '',
    first_name: '',
    last_name: '',
    company: '',
    phone: '',
    email: '',
    address_line_1: '',
    address_line_2: '',
    city: '',
    state: '',
    postcode: '',
    country: 'BD',
    is_default: false,
});

function openAddress(address: CustomerAddress | null): void {
    editingAddress.value = address;
    addressForm.clearErrors();
    addressForm.defaults({
        type: address?.type ?? 'shipping',
        label: address?.label ?? '',
        first_name: address?.first_name ?? props.customer.name.split(' ')[0] ?? '',
        last_name: address?.last_name ?? props.customer.name.split(' ').slice(1).join(' '),
        company: address?.company ?? '',
        phone: address?.phone ?? props.customer.phone ?? '',
        email: address?.email ?? '',
        address_line_1: address?.address_line_1 ?? '',
        address_line_2: address?.address_line_2 ?? '',
        city: address?.city ?? '',
        state: address?.state ?? '',
        postcode: address?.postcode ?? '',
        country: address?.country ?? 'BD',
        is_default: address?.is_default ?? false,
    });
    addressForm.reset();
    addressOpen.value = true;
}

function saveAddress(): void {
    const options = { preserveScroll: true, onSuccess: () => (addressOpen.value = false) };

    if (editingAddress.value) {
        addressForm.put(`${base}/addresses/${editingAddress.value.id}`, options);
    } else {
        addressForm.post(`${base}/addresses`, options);
    }
}

async function deleteAddress(address: CustomerAddress): Promise<void> {
    if (await confirm.ask({ title: 'Delete address', message: `Delete the ${address.type} address "${addressLines(address)[2] ?? ''}"? Past orders keep their copy.`, confirmLabel: 'Delete' })) {
        router.delete(`${base}/addresses/${address.id}`, { preserveScroll: true });
    }
}

/* --- Notes and account -------------------------------------------------------------------- */

const noteForm = useForm({ body: '' });

function addNote(): void {
    noteForm.post(`${base}/notes`, { preserveScroll: true, onSuccess: () => noteForm.reset() });
}

async function deleteNote(note: InternalNote): Promise<void> {
    if (await confirm.ask({ title: 'Delete note', message: 'Delete this note?', confirmLabel: 'Delete' })) {
        router.delete(`${base}/notes/${note.id}`, { preserveScroll: true });
    }
}

async function deleteCustomer(): Promise<void> {
    if (await confirm.ask({ title: 'Delete customer', message: `Delete ${props.customer.name}'s account? They are signed out and can no longer log in. Their orders are kept.`, confirmLabel: 'Delete' })) {
        router.delete(base);
    }
}
</script>

<template>
    <Head :title="customer.name" />
    <PageHeader :title="customer.name" :description="`Customer since ${formatDate(customer.created_at)}`">
        <template #actions>
            <AppButton variant="secondary" href="/admin/customers">Back</AppButton>
            <AppButton v-if="can('customers.update')" icon="pencil" :href="`${base}/edit`">Edit</AppButton>
            <AppButton v-if="can('customers.delete')" variant="danger" icon="trash" @click="deleteCustomer">Delete</AppButton>
        </template>
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Orders</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ stats.orders_count }}</p>
            <p v-if="stats.orders_count !== stats.counted_orders" class="text-xs text-slate-500">{{ stats.orders_count - stats.counted_orders }} cancelled, failed or refunded</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Total spent</p>
            <p class="mt-1 truncate text-2xl font-semibold text-slate-900">{{ money(stats.total_spent) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Average order</p>
            <p class="mt-1 truncate text-2xl font-semibold text-slate-900">{{ money(stats.average_order) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500">Last order</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900">{{ stats.last_order_at ? formatDate(stats.last_order_at) : '—' }}</p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <!-- Orders -->
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="font-semibold text-slate-900">Recent orders</h2>
                    <Link v-if="stats.orders_count > orders.length" :href="`/admin/orders?user_id=${customer.id}`" class="text-sm text-indigo-600 hover:underline">All {{ stats.orders_count }} orders</Link>
                </div>
                <table class="min-w-full divide-y divide-slate-200">
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="order in orders" :key="order.id" class="hover:bg-slate-50">
                            <td class="table-td">
                                <Link :href="`/admin/orders/${order.id}`" class="font-medium text-indigo-600 hover:underline">{{ order.order_number }}</Link>
                            </td>
                            <td class="table-td whitespace-nowrap text-slate-500">{{ formatDateTime(order.placed_at) }}</td>
                            <td class="table-td text-right tabular-nums">{{ order.items_count }} items</td>
                            <td class="table-td text-right font-medium whitespace-nowrap tabular-nums">{{ formatMoney(order.grand_total, order.currency) }}</td>
                            <td class="table-td"><AppBadge :color="orderStatusColor[order.status]">{{ order.status_label }}</AppBadge></td>
                        </tr>
                        <tr v-if="!orders.length">
                            <td class="table-td text-center text-slate-500">No orders yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Addresses -->
            <div class="card p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="font-semibold text-slate-900">Addresses</h2>
                    <AppButton v-if="can('customers.update')" size="sm" variant="secondary" icon="plus" @click="openAddress(null)">Add address</AppButton>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div v-for="address in addresses" :key="address.id" class="rounded-lg border border-slate-200 p-4 text-sm">
                        <div class="mb-2 flex flex-wrap items-center gap-1.5">
                            <AppBadge :color="address.type === 'billing' ? 'indigo' : 'sky'">{{ titleCase(address.type) }}</AppBadge>
                            <AppBadge v-if="address.is_default" color="green">Default</AppBadge>
                            <span v-if="address.label" class="text-xs text-slate-500">{{ address.label }}</span>
                        </div>
                        <p v-for="line in addressLines(address)" :key="line" class="text-slate-700">{{ line }}</p>
                        <p class="text-slate-500">{{ address.phone }}</p>
                        <div v-if="can('customers.update')" class="mt-2 flex gap-1">
                            <AppButton size="sm" variant="ghost" icon="pencil" @click="openAddress(address)">Edit</AppButton>
                            <AppButton size="sm" variant="ghost" icon="trash" class="text-rose-600 hover:text-rose-700" @click="deleteAddress(address)">Delete</AppButton>
                        </div>
                    </div>
                    <p v-if="!addresses.length" class="text-sm text-slate-500">No saved addresses.</p>
                </div>
            </div>

            <!-- Activity -->
            <div class="card p-5">
                <h2 class="mb-4 font-semibold text-slate-900">Activity</h2>
                <ol class="relative space-y-3 border-l border-slate-200 pl-5">
                    <li v-for="entry in activities" :key="entry.id" class="relative text-sm">
                        <span class="absolute top-1.5 -left-[25px] size-2.5 rounded-full bg-slate-300 ring-4 ring-white" />
                        <p class="text-slate-800">{{ entry.description }}</p>
                        <p class="text-xs text-slate-500">
                            {{ formatDateTime(entry.created_at) }}<template v-if="entry.by"> · by {{ entry.by }}</template><template v-if="entry.ip_address"> · {{ entry.ip_address }}</template>
                        </p>
                    </li>
                </ol>
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-3 p-5 text-sm">
                <h2 class="font-semibold text-slate-900">Profile</h2>
                <dl class="space-y-2">
                    <div><dt class="text-xs text-slate-500">Email</dt><dd class="text-slate-800">{{ customer.email }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Phone</dt><dd class="text-slate-800">{{ customer.phone ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Group</dt><dd class="text-slate-800">{{ customer.customer_group?.name ?? 'No group' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Status</dt><dd><AppBadge :color="statusColor">{{ titleCase(customer.status) }}</AppBadge></dd></div>
                    <div><dt class="text-xs text-slate-500">Last sign-in</dt><dd class="text-slate-800">{{ formatDateTime(customer.last_login_at) }}</dd></div>
                    <div><dt class="text-xs text-slate-500">First order</dt><dd class="text-slate-800">{{ stats.first_order_at ? formatDate(stats.first_order_at) : '—' }}</dd></div>
                </dl>
            </div>

            <div class="card space-y-3 p-5">
                <h2 class="font-semibold text-slate-900">Notes</h2>
                <p class="text-xs text-slate-500">Only visible to admins.</p>
                <form v-if="can('customers.update')" class="space-y-2" @submit.prevent="addNote">
                    <FormTextarea v-model="noteForm.body" :rows="2" placeholder="Add a note…" :error="noteForm.errors.body" />
                    <AppButton type="submit" size="sm" :loading="noteForm.processing" :disabled="!noteForm.body.trim()">Add note</AppButton>
                </form>
                <ul class="space-y-3">
                    <li v-for="note in notes" :key="note.id" class="rounded-lg bg-slate-50 p-3 text-sm">
                        <p class="whitespace-pre-line text-slate-800">{{ note.body }}</p>
                        <div class="mt-1 flex items-center justify-between text-xs text-slate-500">
                            <span>{{ note.admin ?? 'Admin' }} · {{ formatDateTime(note.created_at) }}</span>
                            <button v-if="can('customers.update')" type="button" class="text-rose-600 hover:underline" @click="deleteNote(note)">Delete</button>
                        </div>
                    </li>
                    <li v-if="!notes.length" class="text-sm text-slate-400">No notes yet.</li>
                </ul>
            </div>
        </div>
    </div>

    <AppModal v-model:open="addressOpen" :title="editingAddress ? 'Edit address' : 'Add address'" size="lg">
        <form class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="saveAddress">
            <FormSelect
                v-model="addressForm.type"
                label="Type"
                :options="[
                    { value: 'shipping', label: 'Shipping' },
                    { value: 'billing', label: 'Billing' },
                ]"
                :error="addressForm.errors.type"
            />
            <FormInput v-model="addressForm.label" label="Label" placeholder="Home, Office…" :error="addressForm.errors.label" />
            <FormInput v-model="addressForm.first_name" label="First name" :error="addressForm.errors.first_name" required />
            <FormInput v-model="addressForm.last_name" label="Last name" :error="addressForm.errors.last_name" />
            <FormInput v-model="addressForm.phone" type="tel" label="Phone" :error="addressForm.errors.phone" required />
            <FormInput v-model="addressForm.email" type="email" label="Email" :error="addressForm.errors.email" />
            <FormInput v-model="addressForm.company" label="Company" class="sm:col-span-2" :error="addressForm.errors.company" />
            <FormInput v-model="addressForm.address_line_1" label="Address" class="sm:col-span-2" :error="addressForm.errors.address_line_1" required />
            <FormInput v-model="addressForm.address_line_2" label="Address line 2" class="sm:col-span-2" :error="addressForm.errors.address_line_2" />
            <FormInput v-model="addressForm.city" label="City" :error="addressForm.errors.city" required />
            <FormInput v-model="addressForm.state" label="District / state" :error="addressForm.errors.state" />
            <FormInput v-model="addressForm.postcode" label="Postcode" :error="addressForm.errors.postcode" />
            <FormInput v-model="addressForm.country" label="Country code" :error="addressForm.errors.country" />
            <div class="sm:col-span-2">
                <FormCheckbox v-model="addressForm.is_default" :label="`Default ${addressForm.type} address`" />
            </div>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <AppButton variant="secondary" @click="addressOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="addressForm.processing">Save address</AppButton>
            </div>
        </form>
    </AppModal>
</template>
