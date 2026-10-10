<script setup lang="ts">
import { computed } from 'vue';
import type { ReportChart } from '@/types/reports';

const props = defineProps<{ chart: ReportChart }>();

const width = 1000;
const height = 320;
const plot = { left: 76, right: 24, top: 20, bottom: 52 };
const plotWidth = width - plot.left - plot.right;
const plotHeight = height - plot.top - plot.bottom;

const values = computed(() =>
    props.chart.datasets.flatMap((dataset) => dataset.data),
);
const range = computed(() => {
    const minimum = Math.min(0, ...values.value);
    const maximum = Math.max(0, ...values.value);
    if (minimum === maximum) return { minimum: 0, maximum: 1 };
    return { minimum, maximum };
});
const y = (value: number) =>
    plot.top +
    ((range.value.maximum - value) /
        (range.value.maximum - range.value.minimum)) *
        plotHeight;
const x = (index: number) => {
    if (props.chart.labels.length <= 1) return plot.left + plotWidth / 2;
    return (
        plot.left + (index / (props.chart.labels.length - 1)) * plotWidth
    );
};
const gridLines = computed(() =>
    Array.from({ length: 5 }, (_, index) => {
        const value =
            range.value.maximum -
            ((range.value.maximum - range.value.minimum) * index) / 4;
        return { value, y: y(value) };
    }),
);
const labelStep = computed(() =>
    Math.max(1, Math.ceil(props.chart.labels.length / 8)),
);
const compact = new Intl.NumberFormat('id-ID', {
    notation: 'compact',
    maximumFractionDigits: 1,
});
const formatValue = (value: number) => compact.format(value);
const linePath = (data: number[]) =>
    data
        .map(
            (value, index) =>
                `${index === 0 ? 'M' : 'L'} ${x(index)} ${y(value)}`,
        )
        .join(' ');
const barSlot = computed(() => plotWidth / Math.max(1, props.chart.labels.length));
const barWidth = computed(() =>
    Math.max(
        2,
        Math.min(
            32,
            (barSlot.value * 0.72) /
                Math.max(1, props.chart.datasets.length),
        ),
    ),
);
const barX = (labelIndex: number, datasetIndex: number) => {
    const groupWidth = barWidth.value * props.chart.datasets.length;
    return (
        plot.left +
        labelIndex * barSlot.value +
        (barSlot.value - groupWidth) / 2 +
        datasetIndex * barWidth.value
    );
};
</script>

<template>
    <div>
        <div class="h-72 w-full overflow-hidden">
            <svg
                :viewBox="`0 0 ${width} ${height}`"
                class="h-full w-full"
                role="img"
                :aria-label="`Grafik ${chart.datasets.map((item) => item.label).join(', ')}`"
            >
                <g v-for="line in gridLines" :key="line.y">
                    <line
                        :x1="plot.left"
                        :x2="width - plot.right"
                        :y1="line.y"
                        :y2="line.y"
                        class="stroke-border"
                        stroke-width="1"
                    />
                    <text
                        :x="plot.left - 12"
                        :y="line.y + 4"
                        text-anchor="end"
                        class="fill-muted-foreground text-[11px]"
                    >
                        {{ formatValue(line.value) }}
                    </text>
                </g>

                <line
                    v-if="range.minimum < 0"
                    :x1="plot.left"
                    :x2="width - plot.right"
                    :y1="y(0)"
                    :y2="y(0)"
                    class="stroke-foreground/40"
                    stroke-width="1.5"
                />

                <template v-if="chart.type === 'line'">
                    <g
                        v-for="dataset in chart.datasets"
                        :key="dataset.label"
                    >
                        <path
                            :d="linePath(dataset.data)"
                            fill="none"
                            :stroke="dataset.color"
                            stroke-width="3"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                        <circle
                            v-for="(value, index) in dataset.data"
                            v-show="dataset.data.length <= 31"
                            :key="`${dataset.label}-${index}`"
                            :cx="x(index)"
                            :cy="y(value)"
                            r="3.5"
                            class="fill-background"
                            :stroke="dataset.color"
                            stroke-width="2.5"
                        >
                            <title>{{ chart.labels[index] }}: {{ formatValue(value) }}</title>
                        </circle>
                    </g>
                </template>

                <template v-else>
                    <g
                        v-for="(dataset, datasetIndex) in chart.datasets"
                        :key="dataset.label"
                    >
                        <rect
                            v-for="(value, labelIndex) in dataset.data"
                            :key="`${dataset.label}-${labelIndex}`"
                            :x="barX(labelIndex, datasetIndex)"
                            :y="Math.min(y(value), y(0))"
                            :width="barWidth"
                            :height="Math.max(1, Math.abs(y(value) - y(0)))"
                            :fill="dataset.color"
                            rx="3"
                        >
                            <title>{{ chart.labels[labelIndex] }}: {{ formatValue(value) }}</title>
                        </rect>
                    </g>
                </template>

                <template v-for="(label, index) in chart.labels" :key="label">
                    <text
                        v-if="index % labelStep === 0 || index === chart.labels.length - 1"
                        :x="chart.type === 'bar' ? plot.left + index * barSlot + barSlot / 2 : x(index)"
                        :y="height - 20"
                        text-anchor="middle"
                        class="fill-muted-foreground text-[11px]"
                    >
                        {{ label.length > 16 ? `${label.slice(0, 15)}…` : label }}
                    </text>
                </template>
            </svg>
        </div>
        <div class="mt-3 flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm">
            <span
                v-for="dataset in chart.datasets"
                :key="dataset.label"
                class="text-muted-foreground inline-flex items-center gap-2"
            >
                <span
                    class="h-0.5 w-5 rounded-full"
                    :style="{ backgroundColor: dataset.color }"
                />
                {{ dataset.label }}
            </span>
        </div>
    </div>
</template>
