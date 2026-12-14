<script setup lang="ts">
/**
 * Line or column chart over time (up to three series, one shared y-axis), drawn as SVG.
 * Hovering shows every series' value for that point in a tooltip.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

export interface TrendSeries {
    label: string;
    values: number[];
}

const props = withDefaults(
    defineProps<{
        labels: string[];
        series: TrendSeries[];
        type?: 'line' | 'bar';
        height?: number;
        /** Formats values for the axis and tooltip. */
        format?: (value: number) => string;
        /** Short axis format (defaults to compact numbers). */
        axisFormat?: (value: number) => string;
    }>(),
    { type: 'line', height: 260, format: (value: number) => value.toLocaleString(), axisFormat: undefined },
);

/** Categorical slots 1–3 of the validated reference palette (pass all-pairs CVD checks). */
const COLORS = ['#257de0', '#f47230', '#00b894'];
const PADDING = { top: 12, right: 12, bottom: 28, left: 56 };

const root = ref<HTMLElement | null>(null);
const width = ref(640);
const hovered = ref<number | null>(null);
let observer: ResizeObserver | null = null;

onMounted(() => {
    if (!root.value) {
        return;
    }

    width.value = root.value.clientWidth || 640;
    observer = new ResizeObserver(([entry]) => {
        if (entry) {
            width.value = Math.max(240, Math.round(entry.contentRect.width));
        }
    });
    observer.observe(root.value);
});

onBeforeUnmount(() => observer?.disconnect());

const compact = new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 });
const axisLabel = (value: number): string => (props.axisFormat ? props.axisFormat(value) : Math.abs(value) < 10_000 ? value.toLocaleString() : compact.format(value));

const plotWidth = computed(() => width.value - PADDING.left - PADDING.right);
const plotHeight = computed(() => props.height - PADDING.top - PADDING.bottom);
const visibleSeries = computed(() => props.series.slice(0, COLORS.length));

/** Clean axis steps from zero (or the lowest negative value) to the highest value. */
const scale = computed(() => {
    const values = visibleSeries.value.flatMap((series) => series.values);
    const max = Math.max(0, ...values);
    const min = Math.min(0, ...values);
    const span = max - min || 1;
    const rough = span / 4;
    const magnitude = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 2.5, 5, 10].map((factor) => factor * magnitude).find((candidate) => candidate >= rough) ?? rough;
    const low = Math.floor(min / step) * step;
    const high = Math.max(Math.ceil(max / step) * step, low + step);
    const ticks: number[] = [];

    for (let tick = low; tick <= high + step / 2; tick += step) {
        ticks.push(Number(tick.toFixed(10)));
    }

    return { low, high, ticks };
});

const y = (value: number): number => PADDING.top + plotHeight.value - ((value - scale.value.low) / (scale.value.high - scale.value.low)) * plotHeight.value;
const band = computed(() => plotWidth.value / Math.max(1, props.labels.length));
const x = (index: number): number => PADDING.left + band.value * index + band.value / 2;

/** Show at most ~8 x-axis labels so they never collide. */
const labelEvery = computed(() => Math.max(1, Math.ceil(props.labels.length / Math.max(2, Math.floor(plotWidth.value / 90)))));

const lines = computed(() =>
    visibleSeries.value.map((series) => series.values.map((value, index) => `${index === 0 ? 'M' : 'L'}${x(index).toFixed(1)},${y(value).toFixed(1)}`).join(' ')),
);

const bars = computed(() => {
    const count = visibleSeries.value.length;
    const gap = 2;
    const barWidth = Math.max(2, Math.min(24, (band.value * 0.7 - gap * (count - 1)) / count));
    const groupWidth = barWidth * count + gap * (count - 1);
    const zero = y(Math.max(scale.value.low, 0));

    return visibleSeries.value.flatMap((series, seriesIndex) =>
        series.values.map((value, index) => {
            const left = x(index) - groupWidth / 2 + seriesIndex * (barWidth + gap);
            const top = Math.min(y(value), zero);
            const barHeight = Math.abs(zero - y(value));
            const radius = Math.min(4, barWidth / 2, barHeight);
            // Rounded at the data end, square at the baseline.
            const path =
                value >= 0
                    ? `M${left},${zero} V${top + radius} Q${left},${top} ${left + radius},${top} H${left + barWidth - radius} Q${left + barWidth},${top} ${left + barWidth},${top + radius} V${zero} Z`
                    : `M${left},${zero} V${top + barHeight - radius} Q${left},${top + barHeight} ${left + radius},${top + barHeight} H${left + barWidth - radius} Q${left + barWidth},${top + barHeight} ${left + barWidth},${top + barHeight - radius} V${zero} Z`;

            return { key: `${seriesIndex}-${index}`, path, color: COLORS[seriesIndex], index };
        }),
    );
});

function hover(event: MouseEvent): void {
    const bounds = (event.currentTarget as SVGElement).getBoundingClientRect();
    const offset = event.clientX - bounds.left - PADDING.left;
    const index = Math.floor(offset / band.value);

    hovered.value = index >= 0 && index < props.labels.length ? index : null;
}

const tooltipLeft = computed(() => {
    if (hovered.value === null) {
        return 0;
    }

    return Math.min(Math.max(x(hovered.value) + 12, 0), width.value - 190);
});
</script>

<template>
    <div ref="root" class="relative w-full select-none">
        <div v-if="visibleSeries.length > 1" class="mb-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
            <span v-for="(series, index) in visibleSeries" :key="series.label" class="inline-flex items-center gap-1.5">
                <span class="inline-block size-2.5 rounded-sm" :style="{ backgroundColor: COLORS[index] }" />
                {{ series.label }}
            </span>
        </div>

        <svg
            :width="width"
            :height="height"
            :viewBox="`0 0 ${width} ${height}`"
            class="block overflow-visible"
            role="img"
            :aria-label="visibleSeries.map((series) => series.label).join(', ')"
            @mousemove="hover"
            @mouseleave="hovered = null"
        >
            <g>
                <line
                    v-for="tick in scale.ticks"
                    :key="tick"
                    :x1="PADDING.left"
                    :x2="width - PADDING.right"
                    :y1="y(tick)"
                    :y2="y(tick)"
                    :stroke="tick === 0 ? '#cbd5e1' : '#eef2f6'"
                    stroke-width="1"
                />
                <text v-for="tick in scale.ticks" :key="`t${tick}`" :x="PADDING.left - 8" :y="y(tick)" text-anchor="end" dominant-baseline="middle" class="fill-slate-500 text-[11px] tabular-nums">
                    {{ axisLabel(tick) }}
                </text>
                <template v-for="(label, index) in labels" :key="`x${index}`">
                    <text v-if="index % labelEvery === 0" :x="x(index)" :y="height - 8" text-anchor="middle" class="fill-slate-500 text-[11px]">{{ label }}</text>
                </template>
            </g>

            <rect
                v-if="hovered !== null"
                :x="PADDING.left + band * hovered"
                :y="PADDING.top"
                :width="band"
                :height="plotHeight"
                :fill="type === 'bar' ? '#f1f5f9' : 'transparent'"
            />

            <template v-if="type === 'bar'">
                <path v-for="bar in bars" :key="bar.key" :d="bar.path" :fill="bar.color" :opacity="hovered === null || hovered === bar.index ? 1 : 0.55" />
            </template>
            <template v-else>
                <line v-if="hovered !== null" :x1="x(hovered)" :x2="x(hovered)" :y1="PADDING.top" :y2="PADDING.top + plotHeight" stroke="#94a3b8" stroke-width="1" />
                <path v-for="(path, index) in lines" :key="index" :d="path" fill="none" :stroke="COLORS[index]" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                <template v-if="hovered !== null">
                    <circle
                        v-for="(series, index) in visibleSeries"
                        :key="`dot${index}`"
                        :cx="x(hovered)"
                        :cy="y(series.values[hovered] ?? 0)"
                        r="4.5"
                        :fill="COLORS[index]"
                        stroke="#ffffff"
                        stroke-width="2"
                    />
                </template>
            </template>
        </svg>

        <div
            v-if="hovered !== null"
            class="pointer-events-none absolute z-10 w-44 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg"
            :style="{ left: `${tooltipLeft}px`, top: `${visibleSeries.length > 1 ? 28 : 4}px` }"
        >
            <p class="mb-1 font-semibold text-slate-900">{{ labels[hovered] }}</p>
            <p v-for="(series, index) in visibleSeries" :key="series.label" class="flex items-center justify-between gap-2 text-slate-600">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block size-2 rounded-sm" :style="{ backgroundColor: COLORS[index] }" />{{ series.label }}</span>
                <span class="font-medium text-slate-900 tabular-nums">{{ format(series.values[hovered] ?? 0) }}</span>
            </p>
        </div>
    </div>
</template>
