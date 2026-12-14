<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppButton from '@admin/components/ui/AppButton.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { formatDateTime } from '@admin/lib/format';
import type { StockTransfer } from '@admin/types';

defineProps<{ transfer: StockTransfer }>();
</script>

<template>
    <Head :title="transfer.transfer_number" />
    <PageHeader :title="`Transfer ${transfer.transfer_number}`" :description="formatDateTime(transfer.transferred_at)">
        <template #actions>
            <AppButton variant="secondary" href="/admin/stock-transfers">Back</AppButton>
            <AppButton variant="secondary" icon="list" :href="`/admin/stock-movements?search=${encodeURIComponent(transfer.transfer_number)}`">Movements</AppButton>
        </template>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Item</th>
                            <th class="table-th">SKU</th>
                            <th class="table-th text-right">Quantity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in transfer.items ?? []" :key="item.id">
                            <td class="table-td">
                                <Link v-if="item.product_id" :href="`/admin/products/${item.product_id}/edit`" class="font-medium text-slate-900 hover:text-indigo-600">{{ item.product_name }}</Link>
                                <span v-else class="font-medium text-slate-900">{{ item.product_name }}</span>
                                <p v-if="item.variation_label" class="text-xs text-slate-500">{{ item.variation_label }}</p>
                            </td>
                            <td class="table-td text-slate-500">{{ item.sku ?? '—' }}</td>
                            <td class="table-td text-right font-medium tabular-nums">{{ item.quantity }}</td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-slate-50">
                        <tr>
                            <td class="table-td font-medium" colspan="2">Total</td>
                            <td class="table-td text-right font-semibold tabular-nums">{{ transfer.total_quantity }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="card h-fit space-y-4 p-5 text-sm">
            <div>
                <p class="text-xs font-medium text-slate-500 uppercase">From</p>
                <p class="font-medium text-slate-900">{{ transfer.from_warehouse?.name }} <span class="text-slate-400">({{ transfer.from_warehouse?.code }})</span></p>
            </div>
            <div>
                <p class="text-xs font-medium text-slate-500 uppercase">To</p>
                <p class="font-medium text-slate-900">{{ transfer.to_warehouse?.name }} <span class="text-slate-400">({{ transfer.to_warehouse?.code }})</span></p>
            </div>
            <div>
                <p class="text-xs font-medium text-slate-500 uppercase">Transferred by</p>
                <p class="text-slate-900">{{ transfer.admin?.name ?? 'System' }}</p>
            </div>
            <div v-if="transfer.reference">
                <p class="text-xs font-medium text-slate-500 uppercase">Reference</p>
                <p class="text-slate-900">{{ transfer.reference }}</p>
            </div>
            <div v-if="transfer.note">
                <p class="text-xs font-medium text-slate-500 uppercase">Note</p>
                <p class="whitespace-pre-line text-slate-900">{{ transfer.note }}</p>
            </div>
        </div>
    </div>
</template>
