<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { IconName } from '@admin/components/ui/icons';
import {
    type BuilderItem,
    blockEnd,
    canIndent,
    canMoveDown,
    canMoveUp,
    canOutdent,
    depthRange,
    indent,
    moveBlock,
    moveDown,
    moveUp,
    outdent,
    parentIndex,
    removeItem,
} from '@admin/lib/menuTree';
import type { MenuBuilderOptions } from '@admin/types';
import MenuItemEditor from './MenuItemEditor.vue';

const props = defineProps<{
    /** Validation errors per item key, then per field. */
    errors: Record<string, Record<string, string>>;
    icons: Record<string, string>;
    options: MenuBuilderOptions;
}>();

/** The menu as a flat, ordered list with depths (see lib/menuTree). */
const items = defineModel<BuilderItem[]>({ required: true });
/** Keys of the items whose settings panel is open. */
const expanded = defineModel<Set<string>>('expanded', { required: true });

/** Horizontal distance (px) that changes an item's depth by one level while dragging. */
const INDENT_PX = 32;
/** Distance (px) from the viewport edge where dragging scrolls the page. */
const SCROLL_ZONE_PX = 72;

const list = ref<HTMLElement | null>(null);
const drag = ref<{ key: string; startX: number; startDepth: number } | null>(null);
/** Announced to screen readers after a keyboard/button move. */
const announcement = ref('');

const typeLabels: Record<BuilderItem['type'], string> = { custom: 'Custom link', post: 'Post', category: 'Category', heading: 'Heading' };

/** While dragging, the dragged item's submenu collapses into it so the whole block moves as one row. */
const rows = computed(() => {
    const all = items.value;
    const dragIndex = drag.value ? all.findIndex((item) => item.key === drag.value?.key) : -1;
    const hiddenUntil = dragIndex === -1 ? -1 : blockEnd(all, dragIndex);

    return all
        .map((item, index) => {
            const parent = parentIndex(all, index);

            return {
                item,
                index,
                isDragged: index === dragIndex,
                childCount: blockEnd(all, index) - index - 1,
                isMegaColumn: item.depth === 1 && parent !== -1 && all[parent]?.is_mega === true,
                hasErrors: Object.keys(props.errors[item.key] ?? {}).length > 0,
            };
        })
        .filter((row) => !(row.index > dragIndex && row.index < hiddenUntil));
});

function indexOf(key: string): number {
    return items.value.findIndex((item) => item.key === key);
}

function toggle(key: string): void {
    const next = new Set(expanded.value);

    if (!next.delete(key)) {
        next.add(key);
    }

    expanded.value = next;
}

function apply(key: string, action: (list: BuilderItem[], index: number) => BuilderItem[], description: string): void {
    const index = indexOf(key);

    if (index === -1) {
        return;
    }

    const label = items.value[index]?.label || 'Item';
    items.value = action(items.value, index);
    announcement.value = `${label} ${description}.`;
}

function remove(key: string): void {
    apply(key, removeItem, 'removed');
}

/* ---------------------------------------------------------------------------
 | Drag and drop (pointer events: mouse, touch and pen)
 |
 | The list is reordered live. On every move the drop position is the number of
 | other rows whose middle lies above the pointer, and the depth follows the
 | horizontal movement — clamped to what is valid at that position.
 * ------------------------------------------------------------------------- */

function startDrag(event: PointerEvent, key: string): void {
    if (event.button !== 0 && event.pointerType === 'mouse') {
        return;
    }

    const index = indexOf(key);
    const item = items.value[index];

    if (!item) {
        return;
    }

    event.preventDefault();
    drag.value = { key, startX: event.clientX, startDepth: item.depth };
    document.body.style.userSelect = 'none';
    document.body.style.cursor = 'grabbing';

    window.addEventListener('pointermove', onDragMove);
    window.addEventListener('pointerup', endDrag);
    window.addEventListener('pointercancel', endDrag);
}

function onDragMove(event: PointerEvent): void {
    const state = drag.value;
    const container = list.value;

    if (!state || !container) {
        return;
    }

    if (event.clientY < SCROLL_ZONE_PX) {
        window.scrollBy(0, -14);
    } else if (event.clientY > window.innerHeight - SCROLL_ZONE_PX) {
        window.scrollBy(0, 14);
    }

    const index = indexOf(state.key);

    if (index === -1) {
        return;
    }

    let position = 0;

    for (const row of container.querySelectorAll<HTMLElement>('[data-row-key]')) {
        if (row.dataset.rowKey === state.key) {
            continue;
        }

        const box = row.getBoundingClientRect();

        if (event.clientY > box.top + box.height / 2) {
            position++;
        }
    }

    const all = items.value;
    const end = blockEnd(all, index);
    const rest = [...all.slice(0, index), ...all.slice(end)];
    const { min, max } = depthRange(rest, position);
    const wanted = state.startDepth + Math.round((event.clientX - state.startX) / INDENT_PX);
    const depth = Math.max(min, Math.min(max, wanted));

    if (position !== index || depth !== all[index]?.depth) {
        items.value = moveBlock(all, index, position, depth);
    }
}

function endDrag(): void {
    drag.value = null;
    document.body.style.userSelect = '';
    document.body.style.cursor = '';

    window.removeEventListener('pointermove', onDragMove);
    window.removeEventListener('pointerup', endDrag);
    window.removeEventListener('pointercancel', endDrag);
}

onBeforeUnmount(endDrag);

const moveButtons: { icon: IconName; label: string; can: typeof canMoveUp; action: typeof moveUp; description: string }[] = [
    { icon: 'arrowUp', label: 'Move up', can: canMoveUp, action: moveUp, description: 'moved up' },
    { icon: 'arrowDown', label: 'Move down', can: canMoveDown, action: moveDown, description: 'moved down' },
    { icon: 'arrowLeft', label: 'Move out of submenu', can: canOutdent, action: outdent, description: 'moved out one level' },
    { icon: 'arrowRight', label: 'Make sub item of the item above', can: canIndent, action: indent, description: 'nested under the item above' },
];
</script>

<template>
    <div>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>

        <ol ref="list" class="space-y-2">
            <li
                v-for="row in rows"
                :key="row.item.key"
                :data-row-key="row.item.key"
                :style="{ marginLeft: `min(${row.item.depth * 2}rem, ${row.item.depth * 6}%)` }"
                :class="[
                    'overflow-hidden rounded-lg border bg-white transition-shadow',
                    row.isDragged ? 'border-dashed border-indigo-400 shadow-lg ring-2 ring-indigo-500/20' : 'border-slate-200 shadow-sm',
                    row.hasErrors && !row.isDragged ? 'border-rose-300' : '',
                    row.item.is_active ? '' : 'opacity-70',
                ]"
            >
                <div class="flex items-center gap-1 px-2 py-2">
                    <button
                        type="button"
                        class="cursor-grab touch-none rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 active:cursor-grabbing"
                        :aria-label="`Drag ${row.item.label || 'item'} to reorder. Use the arrow buttons to move it with the keyboard.`"
                        @pointerdown="startDrag($event, row.item.key)"
                    >
                        <AppIcon name="grip" />
                    </button>

                    <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" :aria-expanded="expanded.has(row.item.key)" @click="toggle(row.item.key)">
                        <span :class="['truncate text-sm font-medium', row.item.label ? 'text-slate-900' : 'text-slate-400 italic']">
                            {{ row.item.label || '(no label)' }}
                        </span>
                        <span v-if="row.isDragged && row.childCount" class="shrink-0 text-xs text-slate-500">+{{ row.childCount }} nested</span>
                        <AppBadge v-if="row.item.depth === 0 && row.item.is_mega" color="indigo">Mega menu</AppBadge>
                        <AppBadge v-else-if="row.isMegaColumn" color="sky">Column</AppBadge>
                        <AppBadge v-else-if="row.item.depth > 0">Sub item</AppBadge>
                        <AppBadge v-if="!row.item.is_active" color="gray">Hidden</AppBadge>
                        <AppBadge v-if="row.item.reference && !row.item.reference.is_public" color="amber">
                            {{ row.item.reference.exists ? 'Not public' : 'Missing' }}
                        </AppBadge>
                        <AppBadge v-if="row.hasErrors" color="red">Needs attention</AppBadge>
                    </button>

                    <span class="hidden shrink-0 text-xs text-slate-500 sm:inline">{{ typeLabels[row.item.type] }}</span>

                    <div class="flex shrink-0 items-center">
                        <button
                            v-for="button in moveButtons"
                            :key="button.label"
                            type="button"
                            class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-transparent"
                            :disabled="!button.can(items, row.index)"
                            :aria-label="`${button.label}: ${row.item.label}`"
                            :title="button.label"
                            @click="apply(row.item.key, button.action, button.description)"
                        >
                            <AppIcon :name="button.icon" />
                        </button>
                        <button
                            type="button"
                            class="rounded p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                            :aria-expanded="expanded.has(row.item.key)"
                            :aria-label="`${expanded.has(row.item.key) ? 'Close' : 'Edit'} settings: ${row.item.label}`"
                            @click="toggle(row.item.key)"
                        >
                            <AppIcon name="chevronDown" :class="['transition-transform', expanded.has(row.item.key) ? 'rotate-180' : '']" />
                        </button>
                    </div>
                </div>

                <MenuItemEditor
                    v-if="expanded.has(row.item.key) && !row.isDragged"
                    :model-value="row.item"
                    :is-top-level="row.item.depth === 0"
                    :is-mega-column="row.isMegaColumn"
                    :errors="errors[row.item.key] ?? {}"
                    :icons="icons"
                    :options="options"
                    @remove="remove(row.item.key)"
                />
            </li>
        </ol>
    </div>
</template>
