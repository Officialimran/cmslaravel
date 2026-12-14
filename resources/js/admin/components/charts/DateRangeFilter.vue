<script setup lang="ts">
/**
 * Date range with quick presets and an optional "group by" choice, for dashboards and reports.
 */
import { computed, reactive, watch } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';

export interface RangeFilters {
    from: string;
    to: string;
    group: 'day' | 'week' | 'month' | 'year';
}

const props = withDefaults(defineProps<{ filters: RangeFilters; showGroup?: boolean; loading?: boolean }>(), { showGroup: true, loading: false });
const emit = defineEmits<{ apply: [filters: RangeFilters] }>();

const range = reactive<RangeFilters>({ ...props.filters });

watch(
    () => props.filters,
    (filters) => Object.assign(range, filters),
);

const iso = (date: Date): string => {
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);

    return local.toISOString().slice(0, 10);
};

interface Preset {
    key: string;
    label: string;
    range: () => [Date, Date];
}

const today = (): Date => new Date();
const daysAgo = (days: number): Date => {
    const date = today();
    date.setDate(date.getDate() - days);

    return date;
};

const presets: Preset[] = [
    { key: '7d', label: '7 days', range: () => [daysAgo(6), today()] },
    { key: '30d', label: '30 days', range: () => [daysAgo(29), today()] },
    { key: '90d', label: '90 days', range: () => [daysAgo(89), today()] },
    { key: 'month', label: 'This month', range: () => [new Date(today().getFullYear(), today().getMonth(), 1), today()] },
    {
        key: 'last-month',
        label: 'Last month',
        range: () => [new Date(today().getFullYear(), today().getMonth() - 1, 1), new Date(today().getFullYear(), today().getMonth(), 0)],
    },
    { key: 'year', label: 'This year', range: () => [new Date(today().getFullYear(), 0, 1), today()] },
    { key: '12m', label: '12 months', range: () => [new Date(today().getFullYear(), today().getMonth() - 11, 1), today()] },
];

const activePreset = computed(() => presets.find((preset) => {
    const [from, to] = preset.range();

    return iso(from) === range.from && iso(to) === range.to;
})?.key);

const groups: { value: RangeFilters['group']; label: string }[] = [
    { value: 'day', label: 'By day' },
    { value: 'week', label: 'By week' },
    { value: 'month', label: 'By month' },
    { value: 'year', label: 'By year' },
];

/** Grouping that suits a range of this many days. */
function automaticGroup(from: string, to: string): RangeFilters['group'] {
    const days = (new Date(to).getTime() - new Date(from).getTime()) / 86_400_000;

    return days <= 45 ? 'day' : days <= 190 ? 'week' : days <= 1100 ? 'month' : 'year';
}

function choose(preset: Preset): void {
    const [from, to] = preset.range();
    range.from = iso(from);
    range.to = iso(to);
    range.group = automaticGroup(range.from, range.to);
    emit('apply', { ...range });
}

function apply(): void {
    emit('apply', { ...range });
}
</script>

<template>
    <div class="card flex flex-wrap items-end gap-3 p-3">
        <div class="flex flex-wrap gap-1" role="group" aria-label="Quick ranges">
            <button
                v-for="preset in presets"
                :key="preset.key"
                type="button"
                class="rounded-md px-2.5 py-1.5 text-xs font-medium transition"
                :class="activePreset === preset.key ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                :disabled="loading"
                @click="choose(preset)"
            >
                {{ preset.label }}
            </button>
        </div>
        <form class="ml-auto flex flex-wrap items-end gap-2" @submit.prevent="apply">
            <label class="text-xs">
                <span class="form-label">From</span>
                <input v-model="range.from" type="date" class="form-control py-1.5 text-sm" :max="range.to" required />
            </label>
            <label class="text-xs">
                <span class="form-label">To</span>
                <input v-model="range.to" type="date" class="form-control py-1.5 text-sm" :min="range.from" required />
            </label>
            <label v-if="showGroup" class="text-xs">
                <span class="form-label">Show</span>
                <select v-model="range.group" class="form-control py-1.5 text-sm">
                    <option v-for="group in groups" :key="group.value" :value="group.value">{{ group.label }}</option>
                </select>
            </label>
            <AppButton type="submit" size="sm" :loading="loading">Apply</AppButton>
        </form>
    </div>
</template>
