<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { NotificationEmailDraft } from '@admin/types';

const props = withDefaults(
    defineProps<{
        /** Validation errors keyed like the form ("notification_emails.0"). */
        errors: Record<string, string | undefined>;
        max: number;
        disabled?: boolean;
    }>(),
    { disabled: false },
);

const emails = defineModel<NotificationEmailDraft[]>({ required: true });

let newRowCounter = 0;
const list = ref<HTMLElement | null>(null);

const canAdd = computed(() => !props.disabled && emails.value.length < props.max);

async function add(): Promise<void> {
    emails.value = [...emails.value, { key: `new-${++newRowCounter}`, email: '' }];

    await nextTick();
    list.value?.querySelector<HTMLInputElement>('li:last-child input')?.focus();
}

function remove(index: number): void {
    emails.value = emails.value.filter((_, i) => i !== index);
}
</script>

<template>
    <div>
        <div v-if="emails.length === 0" class="rounded-lg border-2 border-dashed border-slate-200 px-6 py-10 text-center">
            <AppIcon name="envelope" class="mx-auto text-slate-400" />
            <p class="mt-2 text-sm font-medium text-slate-700">No notification emails yet</p>
            <p class="mt-1 text-sm text-slate-500">Add the addresses that should be told when someone submits a form on the website.</p>
            <AppButton v-if="canAdd" class="mt-4" variant="secondary" size="sm" icon="plus" @click="add">Add email</AppButton>
        </div>

        <template v-else>
            <ul ref="list" class="space-y-2">
                <li v-for="(row, index) in emails" :key="row.key">
                    <div class="flex items-center gap-2">
                        <label :for="`notification-email-${row.key}`" class="sr-only">Notification email {{ index + 1 }}</label>
                        <div class="relative min-w-0 flex-1">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                                <AppIcon name="envelope" />
                            </span>
                            <input
                                :id="`notification-email-${row.key}`"
                                v-model="row.email"
                                type="email"
                                autocomplete="off"
                                placeholder="name@example.com"
                                :disabled="disabled"
                                :aria-invalid="!!errors[`notification_emails.${index}`]"
                                :class="['form-control pl-10', { 'form-control-error': errors[`notification_emails.${index}`] }]"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-md p-2 text-slate-500 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-30 disabled:hover:bg-transparent"
                            :disabled="disabled"
                            :aria-label="`Remove ${row.email || 'this email'}`"
                            title="Remove"
                            @click="remove(index)"
                        >
                            <AppIcon name="trash" />
                        </button>
                    </div>
                    <p v-if="errors[`notification_emails.${index}`]" class="form-error">{{ errors[`notification_emails.${index}`] }}</p>
                </li>
            </ul>

            <div class="mt-3 flex items-center justify-between gap-3">
                <p class="text-xs text-slate-500">{{ emails.length }} of {{ max }} · Every address gets its own copy of each notification.</p>
                <AppButton v-if="canAdd" variant="secondary" size="sm" icon="plus" @click="add">Add email</AppButton>
            </div>
        </template>

        <p v-if="errors.notification_emails" class="form-error">{{ errors.notification_emails }}</p>
    </div>
</template>
