import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { PermissionName } from '@admin/types';

/**
 * Permission checks against the signed-in admin shared by the server (`auth` prop).
 * Used to hide UI the admin cannot use; every action is re-authorized server-side.
 */
export function usePermissions() {
    const page = usePage();

    const auth = computed(() => page.props.auth);
    const admin = computed(() => auth.value?.admin ?? null);
    const isSuperAdmin = computed(() => auth.value?.is_super_admin ?? false);
    const permissions = computed(() => new Set(auth.value?.permissions ?? []));

    function can(permission: PermissionName): boolean {
        return isSuperAdmin.value || permissions.value.has(permission);
    }

    function canAny(required: PermissionName[]): boolean {
        return required.some(can);
    }

    return { auth, admin, isSuperAdmin, permissions, can, canAny };
}
