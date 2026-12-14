<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDate, formatMoney } from '@admin/lib/format';
import { couponStateColor } from '@admin/lib/orders';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Coupon, CouponType, Paginated } from '@admin/types';

const props = defineProps<{
    coupons: Paginated<Coupon>;
    filters: Record<string, string> | unknown[];
    types: { value: CouponType; label: string }[];
    currency: string;
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', type: '', state: '' }, props.filters, { only: ['coupons', 'filters'] });
const money = (value: string | null | undefined): string => formatMoney(value, props.currency);

const stateLabels: Record<Coupon['state'], string> = { active: 'Active', scheduled: 'Scheduled', expired: 'Expired', used_up: 'Used up', inactive: 'Inactive' };

function discountLabel(coupon: Coupon): string {
    if (coupon.type === 'percentage') {
        return `${Number(coupon.amount)}% off${coupon.max_discount ? ` (max ${money(coupon.max_discount)})` : ''}`;
    }

    return coupon.type === 'fixed_cart' ? `${money(coupon.amount)} off` : 'Free shipping';
}

async function remove(coupon: Coupon): Promise<void> {
    if (await confirm.ask({ title: 'Delete coupon', message: `Delete ${coupon.code}? Orders that used it keep their discount.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/coupons/${coupon.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Coupons" />
    <PageHeader title="Coupons" description="Discount codes. A coupon applies after product discounts; one coupon per order.">
        <template #actions>
            <AppButton v-if="can('coupons.create')" icon="plus" href="/admin/coupons/create">New coupon</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
            <input v-model="filters.search" type="search" placeholder="Code or description…" class="form-control" aria-label="Search coupons" />
            <FormSelect v-model="filters.type" :options="[{ value: '', label: 'Any type' }, ...types]" aria-label="Filter by type" />
            <FormSelect
                v-model="filters.state"
                :options="[
                    { value: '', label: 'Any state' },
                    { value: 'active', label: 'Active' },
                    { value: 'scheduled', label: 'Scheduled' },
                    { value: 'expired', label: 'Expired' },
                    { value: 'inactive', label: 'Inactive' },
                ]"
                aria-label="Filter by state"
            />
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Code</th>
                        <th class="table-th">Discount</th>
                        <th class="table-th">Conditions</th>
                        <th class="table-th">Valid</th>
                        <th class="table-th text-right">Used</th>
                        <th class="table-th">State</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="7" :empty="coupons.data.length === 0" empty-text="No coupons yet." />
                    <tr v-for="coupon in coupons.data" :key="coupon.id" class="align-top hover:bg-slate-50">
                        <td class="table-td">
                            <p class="font-mono font-semibold text-slate-900">{{ coupon.code }}</p>
                            <p class="max-w-xs text-xs text-slate-500">{{ coupon.description }}</p>
                        </td>
                        <td class="table-td whitespace-nowrap">{{ discountLabel(coupon) }}</td>
                        <td class="table-td text-xs text-slate-600">
                            <p v-if="coupon.min_order_amount">Min. order {{ money(coupon.min_order_amount) }}</p>
                            <p v-if="coupon.usage_limit_per_customer">{{ coupon.usage_limit_per_customer }} per customer</p>
                            <p v-if="coupon.exclude_sale_items">Not on sale items</p>
                            <p v-if="!coupon.min_order_amount && !coupon.usage_limit_per_customer && !coupon.exclude_sale_items" class="text-slate-400">None</p>
                        </td>
                        <td class="table-td text-xs whitespace-nowrap text-slate-600">
                            <p>{{ coupon.starts_at ? formatDate(coupon.starts_at) : 'Now' }} – {{ coupon.expires_at ? formatDate(coupon.expires_at) : 'no end' }}</p>
                        </td>
                        <td class="table-td text-right whitespace-nowrap tabular-nums">
                            {{ coupon.used_count }}<span v-if="coupon.usage_limit" class="text-slate-400"> / {{ coupon.usage_limit }}</span>
                            <p v-if="coupon.discount_total && Number(coupon.discount_total) > 0" class="text-xs text-slate-500">{{ money(coupon.discount_total) }} given</p>
                        </td>
                        <td class="table-td"><AppBadge :color="couponStateColor[coupon.state]">{{ stateLabels[coupon.state] }}</AppBadge></td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('coupons.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/coupons/${coupon.id}/edit`">Edit</AppButton>
                                <AppButton v-if="can('coupons.delete')" variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(coupon)">Delete</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DataPagination :meta="coupons.meta" @change="goTo" />
    </div>
</template>
