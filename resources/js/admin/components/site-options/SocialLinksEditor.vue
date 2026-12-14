<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import IconPicker from './IconPicker.vue';
import type { SocialLinkDraft } from '@admin/types';

const props = withDefaults(
    defineProps<{
        platforms: { value: string; label: string }[];
        /** Validation errors keyed like the form ("social_links.0.url"). */
        errors: Record<string, string | undefined>;
        max: number;
        disabled?: boolean;
    }>(),
    { disabled: false },
);

const links = defineModel<SocialLinkDraft[]>({ required: true });

let newLinkCounter = 0;
const iconErrors = ref<Record<string, string | null>>({});
const list = ref<HTMLElement | null>(null);

const platformLabels = computed(() => Object.fromEntries(props.platforms.map((p) => [p.value, p.label])));
const canAdd = computed(() => !props.disabled && links.value.length < props.max);

function platformName(link: SocialLinkDraft): string {
    return link.label.trim() || platformLabels.value[link.platform] || link.platform;
}

function errorFor(index: number, field: string): string | undefined {
    return props.errors[`social_links.${index}.${field}`];
}

async function add(): Promise<void> {
    const used = new Set(links.value.map((link) => link.platform));
    const platform = props.platforms.find((p) => !used.has(p.value) && p.value !== 'other')?.value ?? 'other';

    links.value = [
        ...links.value,
        { key: `new-${++newLinkCounter}`, id: null, platform, label: '', url: '', is_active: true, icon: null, remove_icon: false, icon_url: null },
    ];

    await nextTick();
    list.value?.querySelector<HTMLInputElement>('li:last-child input[type="url"]')?.focus();
}

function remove(index: number): void {
    links.value = links.value.filter((_, i) => i !== index);
}

function move(from: number, to: number): void {
    if (to < 0 || to >= links.value.length || from === to) {
        return;
    }

    const next = [...links.value];
    const [link] = next.splice(from, 1);

    if (link) {
        next.splice(to, 0, link);
        links.value = next;
    }
}

/*
 * Drag and drop: a row only becomes draggable while its handle is pressed, so text inside
 * the inputs can still be selected. Rows swap live as the dragged row passes over them.
 */
const handleIndex = ref<number | null>(null);
const dragIndex = ref<number | null>(null);

function onDragStart(index: number, event: DragEvent): void {
    dragIndex.value = index;
    event.dataTransfer?.setData('text/plain', String(index));
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
    }
}

function onDragEnter(index: number): void {
    if (dragIndex.value === null || dragIndex.value === index) {
        return;
    }

    move(dragIndex.value, index);
    dragIndex.value = index;
}

function onDragEnd(): void {
    dragIndex.value = null;
    handleIndex.value = null;
}
</script>

<template>
    <div>
        <div v-if="links.length === 0" class="rounded-lg border-2 border-dashed border-slate-200 px-6 py-10 text-center">
            <AppIcon name="link" class="mx-auto text-slate-400" />
            <p class="mt-2 text-sm font-medium text-slate-700">No social links yet</p>
            <p class="mt-1 text-sm text-slate-500">Add the profiles you want to show in the website footer.</p>
            <AppButton v-if="canAdd" class="mt-4" variant="secondary" size="sm" icon="plus" @click="add">Add social link</AppButton>
        </div>

        <template v-else>
            <div class="hidden grid-cols-[1.25rem_2.75rem_10rem_10rem_1fr_9.5rem] gap-3 px-3 pb-2 text-xs font-medium text-slate-500 lg:grid">
                <span />
                <span>Icon</span>
                <span>Platform</span>
                <span>Display name</span>
                <span>URL</span>
                <span class="text-right">Status &amp; order</span>
            </div>

            <ul ref="list" class="space-y-2">
                <li
                    v-for="(link, index) in links"
                    :key="link.key"
                    :draggable="handleIndex === index"
                    :class="[
                        'rounded-lg border bg-white p-3 transition',
                        dragIndex === index ? 'border-indigo-300 bg-indigo-50/60 opacity-70 shadow-inner' : 'border-slate-200',
                    ]"
                    @dragstart="onDragStart(index, $event)"
                    @dragenter.prevent="onDragEnter(index)"
                    @dragover.prevent
                    @drop.prevent
                    @dragend="onDragEnd"
                >
                    <div class="flex flex-col gap-3 lg:grid lg:grid-cols-[1.25rem_2.75rem_10rem_10rem_1fr_9.5rem] lg:items-start">
                        <div class="flex items-center gap-3 lg:contents">
                            <button
                                type="button"
                                :disabled="disabled"
                                class="hidden h-11 cursor-grab items-center text-slate-400 hover:text-slate-600 active:cursor-grabbing disabled:cursor-not-allowed lg:flex"
                                aria-label="Drag to reorder"
                                title="Drag to reorder"
                                @pointerdown="handleIndex = disabled ? null : index"
                                @pointerup="handleIndex = null"
                            >
                                <AppIcon name="grip" />
                            </button>

                            <IconPicker
                                v-model:file="link.icon"
                                v-model:removed="link.remove_icon"
                                :label="`${platformName(link)} icon`"
                                :current-url="link.icon_url"
                                :fallback="platformName(link).charAt(0)"
                                :disabled="disabled"
                                @invalid="iconErrors[link.key] = $event"
                            />

                            <span class="text-sm font-medium text-slate-800 lg:hidden">{{ platformName(link) }}</span>
                        </div>

                        <div :class="{ 'opacity-60': !link.is_active }">
                            <label :for="`social-platform-${link.key}`" class="form-label lg:sr-only">Platform</label>
                            <select
                                :id="`social-platform-${link.key}`"
                                v-model="link.platform"
                                :disabled="disabled"
                                :class="['form-control', { 'form-control-error': errorFor(index, 'platform') }]"
                            >
                                <option v-for="platform in platforms" :key="platform.value" :value="platform.value">{{ platform.label }}</option>
                            </select>
                            <p v-if="errorFor(index, 'platform')" class="form-error">{{ errorFor(index, 'platform') }}</p>
                        </div>

                        <div :class="{ 'opacity-60': !link.is_active }">
                            <label :for="`social-label-${link.key}`" class="form-label lg:sr-only">Display name</label>
                            <input
                                :id="`social-label-${link.key}`"
                                v-model="link.label"
                                type="text"
                                maxlength="50"
                                :disabled="disabled"
                                :placeholder="platformLabels[link.platform] ?? 'Optional'"
                                :class="['form-control', { 'form-control-error': errorFor(index, 'label') }]"
                            />
                            <p v-if="errorFor(index, 'label')" class="form-error">{{ errorFor(index, 'label') }}</p>
                        </div>

                        <div :class="{ 'opacity-60': !link.is_active }">
                            <label :for="`social-url-${link.key}`" class="form-label lg:sr-only">URL</label>
                            <input
                                :id="`social-url-${link.key}`"
                                v-model="link.url"
                                type="url"
                                inputmode="url"
                                placeholder="https://"
                                :disabled="disabled"
                                :aria-invalid="!!errorFor(index, 'url')"
                                :class="['form-control', { 'form-control-error': errorFor(index, 'url') }]"
                            />
                            <p v-if="errorFor(index, 'url') || iconErrors[link.key] || errorFor(index, 'icon')" class="form-error">
                                {{ errorFor(index, 'url') ?? iconErrors[link.key] ?? errorFor(index, 'icon') }}
                            </p>
                        </div>

                        <div class="flex h-11 items-center justify-between gap-1 lg:justify-end">
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="link.is_active"
                                :aria-label="`Show ${platformName(link)} on the website`"
                                :title="link.is_active ? 'Visible on the website' : 'Hidden from the website'"
                                :disabled="disabled"
                                :class="[
                                    'relative mr-1 inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60',
                                    link.is_active ? 'bg-emerald-500' : 'bg-slate-300',
                                ]"
                                @click="link.is_active = !link.is_active"
                            >
                                <span :class="['inline-block size-5 rounded-full bg-white shadow transition', link.is_active ? 'translate-x-5' : 'translate-x-0']" />
                            </button>
                            <span class="flex items-center">
                                <button
                                    type="button"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800 disabled:opacity-30 disabled:hover:bg-transparent"
                                    :disabled="disabled || index === 0"
                                    aria-label="Move up"
                                    title="Move up"
                                    @click="move(index, index - 1)"
                                >
                                    <AppIcon name="arrowUp" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800 disabled:opacity-30 disabled:hover:bg-transparent"
                                    :disabled="disabled || index === links.length - 1"
                                    aria-label="Move down"
                                    title="Move down"
                                    @click="move(index, index + 1)"
                                >
                                    <AppIcon name="arrowDown" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-30 disabled:hover:bg-transparent"
                                    :disabled="disabled"
                                    :aria-label="`Delete ${platformName(link)} link`"
                                    title="Delete"
                                    @click="remove(index)"
                                >
                                    <AppIcon name="trash" />
                                </button>
                            </span>
                        </div>
                    </div>
                </li>
            </ul>

            <div class="mt-3 flex items-center justify-between gap-3">
                <p class="text-xs text-slate-500">
                    {{ links.length }} of {{ max }} · Drag rows or use the arrows to change the order. Icons: JPG, PNG or WebP, up to 512 KB.
                </p>
                <AppButton v-if="canAdd" variant="secondary" size="sm" icon="plus" @click="add">Add link</AppButton>
            </div>
        </template>

        <p v-if="errors.social_links" class="form-error">{{ errors.social_links }}</p>
    </div>
</template>
