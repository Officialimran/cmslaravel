<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { titleCase } from '@admin/lib/format';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Guard, Permission } from '@admin/types';

const props = defineProps<{ guard: Guard; permissions: Permission[] }>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const form = useForm({ name: '' });

const groups = computed(() => {
    const byGroup = new Map<string, Permission[]>();
    props.permissions.forEach((p) => byGroup.set(p.group, [...(byGroup.get(p.group) ?? []), p]));

    return [...byGroup.entries()].map(([name, items]) => ({ name, items }));
});

function create(): void {
    form.transform((data) => ({ ...data, guard_name: props.guard })).post('/admin/permissions', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

async function remove(permission: Permission): Promise<void> {
    if (await confirm.ask({ title: 'Delete permission', message: `Delete "${permission.name}"? It will be removed from every role.`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/permissions/${permission.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Permissions" />
    <PageHeader title="Permissions" description="Fine-grained abilities, named module.action. Built-in permissions are used by the application and cannot be deleted." />

    <div class="mb-4 inline-flex rounded-lg border border-slate-200 bg-white p-1" role="tablist">
        <Link
            v-for="option in (['admin', 'user'] as const)"
            :key="option"
            :href="`/admin/permissions?guard=${option}`"
            role="tab"
            preserve-scroll
            :aria-selected="guard === option"
            :class="['rounded-md px-4 py-1.5 text-sm font-medium', guard === option ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100']"
        >
            {{ option === 'admin' ? 'Admin permissions' : 'User permissions' }}
        </Link>
    </div>

    <form v-if="can('permissions.create')" class="card mb-6 flex flex-col gap-3 p-4 sm:flex-row sm:items-start" novalidate @submit.prevent="create">
        <FormInput v-model="form.name" class="flex-1" placeholder="e.g. pages.publish" :error="form.errors.name" aria-label="New permission name" />
        <AppButton type="submit" icon="plus" :loading="form.processing">Add permission</AppButton>
    </form>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="group in groups" :key="group.name" class="card p-4">
            <h2 class="mb-3 text-sm font-semibold text-slate-800">{{ titleCase(group.name) }}</h2>
            <ul class="space-y-2">
                <li v-for="permission in group.items" :key="permission.id" class="flex items-center justify-between gap-2 text-sm">
                    <code class="text-xs text-slate-700">{{ permission.name }}</code>
                    <AppBadge v-if="permission.is_built_in">Built-in</AppBadge>
                    <button
                        v-else-if="can('permissions.delete')"
                        type="button"
                        class="text-xs font-medium text-rose-600 hover:text-rose-700"
                        @click="remove(permission)"
                    >
                        Delete
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
