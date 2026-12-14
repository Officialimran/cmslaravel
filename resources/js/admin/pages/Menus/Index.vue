<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Menu, MenuLocation, Option, Paginated } from '@admin/types';

const props = defineProps<{
    menus: Paginated<Menu>;
    filters: Record<string, string> | unknown[];
    locations: MenuLocation[];
    menuOptions: Option[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '' }, props.filters, { only: ['menus', 'filters'] });

const modalOpen = ref(false);
const form = useForm({ name: '' });

const locationLabels = computed(() => Object.fromEntries(props.locations.map((location) => [location.key, location.label])));
const menuChoices = computed(() => props.menuOptions.map((menu) => ({ value: menu.id, label: menu.name })));

function assignments(): Record<string, number | null> {
    return Object.fromEntries(props.locations.map((location) => [location.key, location.menu_id]));
}

const locationForm = useForm({ locations: assignments() });

// Assignments also change when a menu is saved or deleted elsewhere; keep the form in step.
watch(
    () => props.locations,
    () => {
        locationForm.defaults({ locations: assignments() });
        locationForm.reset();
    },
);

function openForm(): void {
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}

function submit(): void {
    form.post('/admin/menus');
}

function saveLocations(): void {
    locationForm.put('/admin/menu-locations', { preserveScroll: true });
}

async function remove(menu: Menu): Promise<void> {
    const used = menu.locations?.length
        ? ` It is shown in: ${menu.locations.map((key) => locationLabels.value[key] ?? key).join(', ')}.`
        : '';

    if (await confirm.ask({ title: 'Delete menu', message: `Delete "${menu.name}" and all of its items?${used}`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/menus/${menu.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Menus" />
    <PageHeader title="Menus" description="Build the website's navigation and choose where each menu appears.">
        <template #actions>
            <AppButton v-if="can('menus.create')" icon="plus" @click="openForm">New menu</AppButton>
        </template>
    </PageHeader>

    <div class="grid items-start gap-6 xl:grid-cols-3">
        <div class="card overflow-hidden xl:col-span-2">
            <div class="border-b border-slate-200 p-4">
                <input v-model="filters.search" type="search" placeholder="Search menus…" class="form-control sm:max-w-xs" aria-label="Search menus" />
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="table-th">Name</th>
                            <th class="table-th">Locations</th>
                            <th class="table-th">Items</th>
                            <th class="table-th">Status</th>
                            <th class="table-th text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <TableState :colspan="5" :empty="menus.data.length === 0" empty-text="No menus yet. Create one to start building your navigation." />
                        <tr v-for="menu in menus.data" :key="menu.id" class="hover:bg-slate-50">
                            <td class="table-td">
                                <p class="font-medium text-slate-900">{{ menu.name }}</p>
                                <p class="text-xs text-slate-500">{{ menu.slug }}</p>
                            </td>
                            <td class="table-td">
                                <div v-if="menu.locations?.length" class="flex flex-wrap gap-1">
                                    <AppBadge v-for="key in menu.locations" :key="key" color="indigo">{{ locationLabels[key] ?? key }}</AppBadge>
                                </div>
                                <span v-else class="text-slate-400">Not displayed</span>
                            </td>
                            <td class="table-td">{{ menu.items_count ?? 0 }}</td>
                            <td class="table-td">
                                <AppBadge :color="menu.is_active ? 'green' : 'gray'">{{ menu.is_active ? 'Active' : 'Inactive' }}</AppBadge>
                            </td>
                            <td class="table-td">
                                <div class="flex justify-end gap-1">
                                    <AppButton v-if="can('menus.update')" variant="ghost" size="sm" icon="pencil" :href="`/admin/menus/${menu.id}/edit`">
                                        Edit
                                    </AppButton>
                                    <AppButton
                                        v-if="can('menus.delete')"
                                        variant="ghost"
                                        size="sm"
                                        icon="trash"
                                        class="text-rose-600 hover:text-rose-700"
                                        @click="remove(menu)"
                                    >
                                        Delete
                                    </AppButton>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <DataPagination :meta="menus.meta" @change="goTo" />
        </div>

        <section class="card" aria-labelledby="menu-locations-heading">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 id="menu-locations-heading" class="font-semibold text-slate-900">Menu locations</h2>
                <p class="mt-0.5 text-sm text-slate-500">Choose which menu the website shows in each area.</p>
            </div>

            <form class="space-y-4 p-5" novalidate @submit.prevent="saveLocations">
                <div v-for="location in locations" :key="location.key">
                    <FormSelect
                        v-model="locationForm.locations[location.key]"
                        :label="location.label"
                        placeholder="— No menu —"
                        :options="menuChoices"
                        :disabled="!can('menus.update')"
                        :error="(locationForm.errors as Record<string, string>)[`locations.${location.key}`]"
                    />
                    <p class="mt-1 text-xs text-slate-500">{{ location.description }}</p>
                </div>

                <div v-if="can('menus.update')" class="flex justify-end">
                    <AppButton type="submit" :loading="locationForm.processing" :disabled="!locationForm.isDirty">Save locations</AppButton>
                </div>
            </form>
        </section>
    </div>

    <AppModal v-model:open="modalOpen" title="New menu">
        <form id="menu-form" class="space-y-4" novalidate @submit.prevent="submit">
            <FormInput v-model="form.name" label="Menu name" placeholder="Main menu" :error="form.errors.name" required />
            <p class="text-sm text-slate-500">You can add items and pick a display location on the next screen.</p>
        </form>
        <template #footer>
            <AppButton variant="secondary" @click="modalOpen = false">Cancel</AppButton>
            <AppButton type="submit" form="menu-form" :loading="form.processing">Create menu</AppButton>
        </template>
    </AppModal>
</template>
