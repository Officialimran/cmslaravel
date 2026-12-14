<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatMoney } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { ShippingMethod, ShippingZone } from '@admin/types';

const props = defineProps<{ zones: ShippingZone[]; currency: string }>();

const { can } = usePermissions();
const confirm = useConfirmStore();

function methodSummary(method: ShippingMethod): string {
    if (method.type === 'free_shipping') {
        return method.min_amount ? `Free over ${formatMoney(method.min_amount, props.currency)}` : 'Free';
    }

    return Number(method.cost) > 0 ? formatMoney(method.cost, props.currency) : 'Free';
}

async function remove(zone: ShippingZone): Promise<void> {
    if (await confirm.ask({ title: 'Delete shipping zone', message: `Delete "${zone.name}" and its ${zone.methods.length} methods?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/shipping-zones/${zone.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Shipping zones" />
    <PageHeader title="Shipping zones" description="The first active zone (top to bottom) that contains the delivery address supplies the delivery options.">
        <template #actions>
            <AppButton v-if="can('shipping.update')" icon="plus" href="/admin/shipping-zones/create">New zone</AppButton>
        </template>
    </PageHeader>

    <div class="space-y-4">
        <div v-if="zones.length === 0" class="card p-8 text-center text-sm text-slate-500">No shipping zones yet. Without zones the store cannot deliver anywhere.</div>
        <div v-for="zone in zones" :key="zone.id" class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="flex items-center gap-2 font-semibold text-slate-900">
                        {{ zone.name }}
                        <AppBadge v-if="!zone.is_active" color="gray">Inactive</AppBadge>
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ zone.locations.map((location) => (location.region ? `${location.region}, ${location.country}` : location.country)).join(' · ') }}
                    </p>
                </div>
                <div v-if="can('shipping.update')" class="flex gap-1">
                    <AppButton variant="ghost" size="sm" icon="pencil" :href="`/admin/shipping-zones/${zone.id}/edit`">Edit</AppButton>
                    <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600 hover:text-rose-700" @click="remove(zone)">Delete</AppButton>
                </div>
            </div>
            <ul class="mt-4 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                <li v-for="method in zone.methods" :key="method.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                    <div>
                        <span class="font-medium text-slate-800">{{ method.name }}</span>
                        <span v-if="method.delivery_estimate" class="text-slate-500"> · {{ method.delivery_estimate }}</span>
                        <AppBadge v-if="!method.is_active" color="gray" class="ml-2">Off</AppBadge>
                    </div>
                    <span class="text-slate-600 tabular-nums">{{ methodSummary(method) }}</span>
                </li>
                <li v-if="zone.methods.length === 0" class="px-4 py-2.5 text-slate-400">No delivery options in this zone.</li>
            </ul>
        </div>
    </div>
</template>
