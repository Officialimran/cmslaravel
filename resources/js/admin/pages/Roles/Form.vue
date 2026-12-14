<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { titleCase } from '@admin/lib/format';
import type { Guard, Permission, Role } from '@admin/types';

const props = defineProps<{ role: Role | null; guard: Guard; permissions: Permission[] }>();

const { can } = usePermissions();
const isEditing = computed(() => props.role !== null);

const form = useForm({
    name: props.role?.name ?? '',
    guard_name: props.guard,
    permissions: [...(props.role?.permissions ?? [])],
});

/** Permissions grouped by module ("posts.view" → "posts"). */
const groups = computed(() => {
    const byGroup = new Map<string, Permission[]>();
    props.permissions.forEach((p) => byGroup.set(p.group, [...(byGroup.get(p.group) ?? []), p]));

    return [...byGroup.entries()].map(([name, items]) => ({ name, items }));
});

/**
 * Non-super admins cannot grant admin permissions they don't hold (the server rejects it),
 * so those checkboxes are locked unless the role already has them.
 */
function isLocked(permission: Permission): boolean {
    return props.guard === 'admin' && !can(permission.name) && !props.role?.permissions?.includes(permission.name);
}

function isGroupChecked(items: Permission[]): boolean {
    return items.every((p) => form.permissions.includes(p.name));
}

function toggleGroup(items: Permission[], checked: boolean): void {
    const selected = new Set(form.permissions);
    items.filter((p) => !isLocked(p)).forEach((p) => (checked ? selected.add(p.name) : selected.delete(p.name)));
    form.permissions = [...selected];
}

function submit(): void {
    if (props.role) {
        form.transform(({ name, permissions }) => ({ name, permissions })).put(`/admin/roles/${props.role.id}`);
    } else {
        form.post('/admin/roles');
    }
}
</script>

<template>
    <Head :title="isEditing ? 'Edit role' : 'New role'" />
    <PageHeader
        :title="isEditing ? `Edit role: ${role?.name}` : `New ${guard === 'admin' ? 'admin' : 'user'} role`"
        description="Choose which actions accounts with this role can perform."
    >
        <template #actions>
            <AppButton variant="secondary" :href="`/admin/roles?guard=${guard}`">Back</AppButton>
        </template>
    </PageHeader>

    <form class="space-y-6" novalidate @submit.prevent="submit">
        <div class="card grid gap-4 p-5 sm:grid-cols-2">
            <FormInput
                v-model="form.name"
                label="Role name"
                :error="form.errors.name"
                :disabled="role?.is_system"
                :hint="role?.is_system ? 'System roles cannot be renamed.' : undefined"
                required
            />
            <div>
                <span class="form-label">Applies to</span>
                <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">
                    {{ guard === 'admin' ? 'Admin panel accounts' : 'Website users' }}
                </p>
                <p v-if="form.errors.guard_name" class="form-error">{{ form.errors.guard_name }}</p>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 font-semibold text-slate-900">Permissions</h2>
            <p v-if="form.errors.permissions" class="form-error mb-4">{{ form.errors.permissions }}</p>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <fieldset v-for="group in groups" :key="group.name" class="rounded-lg border border-slate-200 p-4">
                    <legend class="px-1">
                        <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                            <input
                                type="checkbox"
                                class="size-4 rounded border-slate-300 text-indigo-600"
                                :checked="isGroupChecked(group.items)"
                                @change="toggleGroup(group.items, ($event.target as HTMLInputElement).checked)"
                            />
                            {{ titleCase(group.name) }}
                        </label>
                    </legend>
                    <div class="mt-2 space-y-2">
                        <label
                            v-for="permission in group.items"
                            :key="permission.id"
                            :class="['flex items-center gap-2 text-sm', isLocked(permission) ? 'text-slate-400' : 'text-slate-700']"
                            :title="isLocked(permission) ? 'You cannot grant a permission you do not have.' : undefined"
                        >
                            <input
                                v-model="form.permissions"
                                type="checkbox"
                                :value="permission.name"
                                :disabled="isLocked(permission)"
                                class="size-4 rounded border-slate-300 text-indigo-600 disabled:opacity-40"
                            />
                            <code class="text-xs">{{ permission.name }}</code>
                        </label>
                    </div>
                </fieldset>
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <AppButton variant="secondary" :href="`/admin/roles?guard=${guard}`">Cancel</AppButton>
            <AppButton type="submit" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create role' }}</AppButton>
        </div>
    </form>
</template>
