<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Download } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import ReportChart from '@/components/reports/ReportChart.vue';
import { Button } from '@/components/ui/button';
import {
    DateRangePicker,
    type DateRangePreset,
    type DateRangeValue,
} from '@/components/ui/date-picker';
import type { ReportDefinition, ReportPayload } from '@/types/reports';
import { resolveReportIcon } from './reportIcons';

type Location = { id: number; name: string; code: string };

const props = defineProps<{
    report: ReportDefinition;
    filters: { from: string; to: string; location_id: number | null };
    locations: Location[];
    payload: ReportPayload;
}>();

const filters = reactive({
    period: {
        from: props.filters.from,
        to: props.filters.to,
    } as DateRangeValue,
    location: props.filters.location_id
        ? String(props.filters.location_id)
        : 'all',
});
const locationOptions = computed(() => [
    { value: 'all', label: 'Semua lokasi' },
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: location.name,
    })),
]);

const ymd = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const today = new Date();
const periodPresets: DateRangePreset[] = [
    { label: 'Hari ini', from: ymd(today), to: ymd(today) },
    {
        label: '7 hari',
        from: ymd(new Date(today.getFullYear(), today.getMonth(), today.getDate() - 6)),
        to: ymd(today),
    },
    {
        label: 'Bulan ini',
        from: ymd(new Date(today.getFullYear(), today.getMonth(), 1)),
        to: ymd(today),
    },
    {
        label: 'Bulan lalu',
        from: ymd(new Date(today.getFullYear(), today.getMonth() - 1, 1)),
        to: ymd(new Date(today.getFullYear(), today.getMonth(), 0)),
    },
];

watch(
    [() => filters.period.from, () => filters.period.to, () => filters.location],
    applyFilters,
);

function applyFilters() {
    if (!filters.period.from || !filters.period.to) return;
    router.get(
        `/reports/${props.report.slug}`,
        {
            from: filters.period.from,
            to: filters.period.to,
            location_id:
                filters.location === 'all' ? undefined : filters.location,
        },
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        },
    );
}

const exportUrl = computed(() => {
    const params = new URLSearchParams({
        from: filters.period.from,
        to: filters.period.to,
    });
    if (filters.location !== 'all') {
        params.set('location_id', filters.location);
    }
    return `/reports/${props.report.slug}/export/csv?${params.toString()}`;
});

const alignmentClass = (align: 'left' | 'center' | 'right') => ({
    'text-left': align === 'left',
    'text-center': align === 'center',
    'text-right': align === 'right',
});

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Laporan', href: '/reports' },
            { title: 'Detail laporan', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="report.title" />
    <main class="app-page">
        <header class="app-page-header">
            <div class="flex items-start gap-3 sm:gap-4">
                <Button as-child variant="outline" size="icon" class="shrink-0">
                    <Link href="/reports" aria-label="Kembali ke daftar laporan">
                        <ArrowLeft class="size-4" />
                    </Link>
                </Button>
                <div
                    class="bg-accent text-primary flex size-11 shrink-0 items-center justify-center rounded-xl border border-primary/10"
                >
                    <component
                        :is="resolveReportIcon(report.icon)"
                        class="size-5"
                    />
                </div>
                <div>
                    <h1 class="app-page-title">{{ report.title }}</h1>
                    <p class="text-muted-foreground mt-1 max-w-2xl">
                        {{ report.description }}
                    </p>
                </div>
            </div>
        </header>

        <section class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <DateRangePicker
                v-model="filters.period"
                :presets="periodPresets"
                placeholder="Pilih periode laporan"
                class="sm:w-72"
            />
            <CustomSelect
                v-model="filters.location"
                :options="locationOptions"
                placeholder="Semua lokasi"
                class="sm:w-56"
            />
            <Button
                as="a"
                variant="outline"
                size="field"
                :href="exportUrl"
                class="sm:ml-auto"
            >
                <Download class="size-4" />
                Unduh CSV
            </Button>
        </section>

        <section
            class="grid gap-4 sm:grid-cols-2"
            :class="payload.kpis.length > 4 ? 'xl:grid-cols-3' : 'xl:grid-cols-4'"
        >
            <article v-for="kpi in payload.kpis" :key="kpi.key" class="app-card">
                <div class="app-card-body flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-muted-foreground text-sm font-medium">
                            {{ kpi.label }}
                        </p>
                        <p class="mt-2 truncate text-xl font-semibold tabular-nums">
                            {{ kpi.value }}
                        </p>
                        <p v-if="kpi.hint" class="text-muted-foreground mt-1 text-xs">
                            {{ kpi.hint }}
                        </p>
                    </div>
                    <div
                        class="bg-accent text-primary flex size-9 shrink-0 items-center justify-center rounded-lg"
                    >
                        <component :is="resolveReportIcon(kpi.icon)" class="size-4" />
                    </div>
                </div>
            </article>
        </section>

        <section v-if="payload.chart.labels.length" class="app-card">
            <div class="app-card-header">
                <h2 class="font-semibold">Pergerakan selama periode</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Arah nilai harian berdasarkan tanggal operasional lokasi.
                </p>
            </div>
            <div class="app-card-body">
                <ReportChart :chart="payload.chart" />
            </div>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Rincian laporan</h2>
                <p v-if="payload.table.note" class="text-muted-foreground mt-1 text-sm">
                    {{ payload.table.note }}
                </p>
            </div>
            <div v-if="payload.table.rows.length" class="overflow-x-auto">
                <table class="w-full min-w-max text-sm">
                    <thead class="bg-muted/60 border-y">
                        <tr>
                            <th
                                v-for="column in payload.table.columns"
                                :key="column.key"
                                class="text-muted-foreground px-4 py-3 font-medium"
                                :class="alignmentClass(column.align)"
                            >
                                {{ column.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="(row, rowIndex) in payload.table.rows"
                            :key="rowIndex"
                            class="hover:bg-muted/35"
                        >
                            <td
                                v-for="column in payload.table.columns"
                                :key="column.key"
                                class="px-4 py-3 tabular-nums"
                                :class="alignmentClass(column.align)"
                            >
                                {{ row[column.key] }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="app-card-body py-16 text-center">
                <component
                    :is="resolveReportIcon(report.icon)"
                    class="text-muted-foreground mx-auto size-8"
                />
                <h2 class="mt-4 font-semibold">Belum ada data</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Pilih periode atau lokasi lain untuk melihat laporan.
                </p>
            </div>
        </section>
    </main>
</template>
