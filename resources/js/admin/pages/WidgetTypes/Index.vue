<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { WidgetTypeRecord } from '@admin/types';

defineProps<{ types: WidgetTypeRecord[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();

async function remove(type: WidgetTypeRecord): Promise<void> {
    if (await confirm.ask({ title: 'Delete widget', message: `Delete "${type.label}"? This cannot be undone.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/widget-types/${type.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Widgets" />
    <PageHeader title="Widgets" description="Widget definitions and their fields. Add these widgets to posts and blogs; the API exposes them.">
        <template #actions>
            <AppButton v-if="can('widget-types.create')" icon="plus" href="/admin/widget-types/create">New widget</AppButton>
        </template>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th">Type</th>
                        <th class="table-th">Custom fields</th>
                        <th class="table-th">Entries</th>
                        <th class="table-th">In use</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="6" :empty="types.length === 0" />
                    <tr v-for="type in types" :key="type.id" class="hover:bg-slate-50">
                        <td class="table-td max-w-sm">
                            <div class="flex items-center gap-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><AppIcon :name="type.icon" /></span>
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900">{{ type.label }}</p>
                                    <p class="truncate font-mono text-xs text-slate-500">{{ type.key }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="table-td">
                            <div class="flex max-w-xs flex-wrap gap-1">
                                <AppBadge v-for="field in type.fields" :key="field.key" color="indigo">{{ field.label }}</AppBadge>
                                <span v-if="type.fields.length === 0" class="text-sm text-slate-400">Common fields only</span>
                            </div>
                        </td>
                        <td class="table-td whitespace-nowrap">{{ type.items ? `${type.items.label} (${type.items.fields.length} fields)` : '—' }}</td>
                        <td class="table-td">{{ type.widgets_count ?? 0 }}</td>
                        <td class="table-td">
                            <AppBadge :color="type.is_active ? 'green' : 'gray'">{{ type.is_active ? 'Active' : 'Inactive' }}</AppBadge>
                        </td>
                        <td class="table-td">
                            <div class="flex justify-end gap-1">
                                <AppButton v-if="can('widget-types.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/widget-types/${type.id}/edit`">Edit</AppButton>
                                <AppButton
                                    v-if="can('widget-types.delete')"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    class="text-rose-600 hover:text-rose-700"
                                    :disabled="(type.widgets_count ?? 0) > 0"
                                    :title="(type.widgets_count ?? 0) > 0 ? 'Used by widgets on posts or blogs: deactivate it instead.' : undefined"
                                    @click="remove(type)"
                                >
                                    Delete
                                </AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
