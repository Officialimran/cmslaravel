<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AddItemsPanel from '@admin/components/menus/AddItemsPanel.vue';
import MenuItemTree from '@admin/components/menus/MenuItemTree.vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { type BuilderItem, fromServer, toPayload } from '@admin/lib/menuTree';
import { useConfirmStore } from '@admin/stores/confirm';
import { useToastStore } from '@admin/stores/toast';
import type { Menu, MenuBuilderOptions, MenuLocation, Option } from '@admin/types';

const props = defineProps<{
    menu: Menu;
    locations: MenuLocation[];
    icons: Record<string, string>;
    options: MenuBuilderOptions;
    categoryOptions: Option[];
    postOptions: Option[];
    postSearch: string;
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const toast = useToastStore();
const canUpdate = computed(() => can('menus.update'));

const form = useForm({
    name: props.menu.name,
    slug: props.menu.slug,
    description: props.menu.description ?? '',
    is_active: props.menu.is_active,
    locations: [...(props.menu.locations ?? [])],
});

const items = ref<BuilderItem[]>(fromServer(props.menu.items ?? []));
const expanded = ref(new Set<string>());

/** What the server currently has, to tell whether there is anything to save. */
function snapshot(): string {
    return JSON.stringify([form.data(), toPayload(items.value)]);
}

const savedSnapshot = ref(snapshot());
const isDirty = computed(() => snapshot() !== savedSnapshot.value);

// After a save the server returns the menu with real ids for new items: adopt them.
watch(
    () => props.menu,
    (menu) => {
        form.defaults({
            name: menu.name,
            slug: menu.slug,
            description: menu.description ?? '',
            is_active: menu.is_active,
            locations: [...(menu.locations ?? [])],
        });
        form.reset();
        items.value = fromServer(menu.items ?? []);
        expanded.value = new Set();
        savedSnapshot.value = snapshot();
    },
);

/** Every validation error by its full path, including nested ones the form's own type does not know ("items.3.label"). */
const errors = computed(() => form.errors as Record<string, string | undefined>);

/** Item errors regrouped per item key and field, so each row can show its own. */
const itemErrors = computed(() => {
    const grouped: Record<string, Record<string, string>> = {};

    for (const [path, message] of Object.entries(form.errors as Record<string, string>)) {
        const match = /^items\.(\d+)\.(.+)$/.exec(path);
        const item = match ? items.value[Number(match[1])] : undefined;

        if (match?.[2] && item) {
            (grouped[item.key] ??= {})[match[2]] = message;
        }
    }

    return grouped;
});

const atItemLimit = computed(() => items.value.length >= props.options.maxItems);

function addItems(added: BuilderItem[]): void {
    const room = props.options.maxItems - items.value.length;

    if (added.length > room) {
        toast.error(`A menu can hold up to ${props.options.maxItems} items.`);
    }

    const accepted = added.slice(0, Math.max(0, room));

    if (accepted.length === 0) {
        return;
    }

    items.value = [...items.value, ...accepted];

    // A lone new item opens for editing straight away.
    const only = accepted.length === 1 ? accepted[0] : undefined;

    if (only) {
        expanded.value = new Set([...expanded.value, only.key]);
    }
}

function save(): void {
    form.transform((data) => ({ ...data, items: toPayload(items.value) })).put(`/admin/menus/${props.menu.id}`, {
        preserveScroll: true,
        onError: () => {
            // Open every item that has a problem so the messages are visible.
            expanded.value = new Set([...expanded.value, ...Object.keys(itemErrors.value)]);
            toast.error('The menu could not be saved. Please fix the highlighted fields.');
        },
    });
}

async function destroy(): Promise<void> {
    const used = props.menu.locations?.length ? ' It will disappear from the website locations it is assigned to.' : '';

    if (await confirm.ask({ title: 'Delete menu', message: `Delete "${props.menu.name}" and all of its items?${used}`, confirmLabel: 'Delete' })) {
        savedSnapshot.value = snapshot();
        router.delete(`/admin/menus/${props.menu.id}`);
    }
}

/** Menu assigned to a location, when it is a different menu (saving would replace it). */
function occupiedBy(location: MenuLocation): string | null {
    return location.menu_id !== null && location.menu_id !== props.menu.id ? location.menu_name : null;
}

function warnBeforeUnload(event: BeforeUnloadEvent): void {
    if (isDirty.value) {
        event.preventDefault();
    }
}

// Leaving through an in-app link would silently drop unsaved changes, so ask first.
let stopNavigationGuard: (() => void) | undefined;

onMounted(() => {
    window.addEventListener('beforeunload', warnBeforeUnload);
    stopNavigationGuard = router.on('before', (event) => {
        const leaving = event.detail.visit.method === 'get' && event.detail.visit.url.pathname !== window.location.pathname;

        return !(leaving && isDirty.value) || window.confirm('This menu has unsaved changes. Leave without saving?');
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    stopNavigationGuard?.();
});
</script>

<template>
    <Head :title="`Edit menu: ${menu.name}`" />
    <PageHeader :title="`Edit menu: ${menu.name}`" description="Add items, drag them into order, and nest them to build dropdowns and mega menus.">
        <template #actions>
            <AppBadge v-if="isDirty" color="amber">Unsaved changes</AppBadge>
            <AppButton variant="secondary" href="/admin/menus">Back</AppButton>
            <AppButton v-if="can('menus.delete')" variant="ghost" icon="trash" class="text-rose-600 hover:text-rose-700" @click="destroy">Delete</AppButton>
            <AppButton v-if="canUpdate" icon="check" :loading="form.processing" @click="save">Save menu</AppButton>
        </template>
    </PageHeader>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:sticky lg:top-20">
            <AddItemsPanel
                :post-options="postOptions"
                :post-search="postSearch"
                :category-options="categoryOptions"
                :disabled="atItemLimit"
                @add="addItems"
            />
        </div>

        <div class="space-y-6 lg:col-span-2">
            <section class="card" aria-labelledby="menu-structure-heading">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h2 id="menu-structure-heading" class="font-semibold text-slate-900">Menu structure</h2>
                        <p class="mt-0.5 text-sm text-slate-500">
                            Drag the handle to reorder; drag right to nest an item under the one above. The arrow buttons do the same from the keyboard.
                        </p>
                    </div>
                    <span class="text-xs text-slate-500">{{ items.length }} / {{ options.maxItems }} items</span>
                </div>

                <div class="p-5">
                    <p v-if="errors.items" class="form-error mb-3">{{ errors.items }}</p>

                    <div v-if="items.length === 0" class="rounded-lg border-2 border-dashed border-slate-200 px-6 py-12 text-center">
                        <p class="font-medium text-slate-700">This menu is empty</p>
                        <p class="mt-1 text-sm text-slate-500">Add a custom link, a post, a category or a heading from the panel to get started.</p>
                    </div>

                    <MenuItemTree v-else v-model="items" v-model:expanded="expanded" :errors="itemErrors" :icons="icons" :options="options" />
                </div>
            </section>

            <section class="card" aria-labelledby="menu-settings-heading">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 id="menu-settings-heading" class="font-semibold text-slate-900">Menu settings</h2>
                </div>

                <form class="space-y-6 p-5" novalidate @submit.prevent="save">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormInput v-model="form.name" label="Menu name" :error="form.errors.name" required />
                        <FormInput
                            v-model="form.slug"
                            label="Slug"
                            :error="form.errors.slug"
                            hint="Identifies the menu in templates and the API. Leave blank to generate from the name."
                        />
                    </div>
                    <FormTextarea v-model="form.description" label="Description" :rows="2" :error="form.errors.description" />

                    <fieldset>
                        <legend class="form-label">Display location</legend>
                        <p class="mb-2 text-xs text-slate-500">Where on the website this menu appears. Each location shows one menu.</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label
                                v-for="location in locations"
                                :key="location.key"
                                class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50"
                            >
                                <input
                                    v-model="form.locations"
                                    type="checkbox"
                                    :value="location.key"
                                    class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                <span class="text-sm">
                                    <span class="font-medium text-slate-700">{{ location.label }}</span>
                                    <span class="block text-slate-500">{{ location.description }}</span>
                                    <span v-if="occupiedBy(location)" class="mt-1 block text-xs text-amber-700">
                                        Currently shows “{{ occupiedBy(location) }}” — ticking this replaces it.
                                    </span>
                                </span>
                            </label>
                        </div>
                        <p v-if="form.errors.locations" class="form-error">{{ form.errors.locations }}</p>
                    </fieldset>

                    <FormCheckbox v-model="form.is_active" label="Active" description="An inactive menu is hidden everywhere on the website." />

                    <div v-if="canUpdate" class="flex justify-end border-t border-slate-200 pt-4">
                        <AppButton type="submit" icon="check" :loading="form.processing">Save menu</AppButton>
                    </div>
                </form>
            </section>
        </div>
    </div>
</template>
