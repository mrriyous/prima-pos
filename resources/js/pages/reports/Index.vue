<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BarChart3,
    ChevronRight,
    CircleDollarSign,
    Search,
    Settings2,
    ShoppingBag,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { ReportDefinition } from '@/types/reports';
import { resolveReportIcon } from './reportIcons';

type Category = { key: string; label: string };

const props = defineProps<{
    reports: ReportDefinition[];
    categories: Category[];
}>();

const search = ref('');
const activeCategory = ref('all');
const tabs = computed(() => [
    { key: 'all', label: 'Semua laporan' },
    ...props.categories,
]);
const filteredReports = computed(() => {
    const term = search.value.trim().toLocaleLowerCase('id');
    return props.reports.filter((report) => {
        if (
            activeCategory.value !== 'all' &&
            report.category !== activeCategory.value
        ) {
            return false;
        }
        return (
            term === '' ||
            report.title.toLocaleLowerCase('id').includes(term) ||
            report.description.toLocaleLowerCase('id').includes(term)
        );
    });
});
const categoryLabel = (category: string) =>
    props.categories.find((item) => item.key === category)?.label ?? category;
const categoryIcon = (category: string) => {
    if (category === 'sales') return ShoppingBag;
    if (category === 'finance') return CircleDollarSign;
    return Settings2;
};

defineOptions({
    layout: { breadcrumbs: [{ title: 'Laporan', href: '/reports' }] },
});
</script>

<template>
    <Head title="Laporan" />
    <main class="app-page">
        <header class="app-page-header">
            <div class="flex items-start gap-4">
                <div
                    class="bg-primary text-primary-foreground flex size-12 shrink-0 items-center justify-center rounded-xl"
                >
                    <BarChart3 class="size-6" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="app-page-title">Laporan</h1>
                        <span
                            class="bg-muted text-muted-foreground rounded-full px-2.5 py-0.5 text-xs font-medium"
                        >
                            {{ reports.length }} laporan
                        </span>
                    </div>
                    <p class="text-muted-foreground mt-1 max-w-2xl">
                        Pilih laporan untuk meninjau penjualan, laba, pembayaran,
                        retur, dan rekonsiliasi kas.
                    </p>
                </div>
            </div>
        </header>

        <section class="space-y-4">
            <div class="relative max-w-xl">
                <Search
                    class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                />
                <Input
                    v-model="search"
                    class="pl-10"
                    placeholder="Cari nama atau isi laporan"
                />
            </div>

            <div
                class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                role="tablist"
                aria-label="Kategori laporan"
            >
                <Button
                    v-for="tab in tabs"
                    :key="tab.key"
                    type="button"
                    size="sm"
                    :variant="activeCategory === tab.key ? 'default' : 'outline'"
                    class="shrink-0 rounded-full"
                    role="tab"
                    :aria-selected="activeCategory === tab.key"
                    @click="activeCategory = tab.key"
                >
                    <component
                        :is="categoryIcon(tab.key)"
                        v-if="tab.key !== 'all'"
                        class="size-4"
                    />
                    {{ tab.label }}
                </Button>
            </div>
        </section>

        <section class="app-card overflow-hidden">
            <div v-if="filteredReports.length" class="divide-y">
                <Link
                    v-for="report in filteredReports"
                    :key="report.slug"
                    :href="`/reports/${report.slug}`"
                    class="focus-visible:ring-primary group flex items-start gap-4 p-4 outline-none transition-colors hover:bg-muted/45 focus-visible:ring-2 focus-visible:ring-inset sm:p-5"
                >
                    <div
                        class="bg-accent text-primary mt-0.5 flex size-11 shrink-0 items-center justify-center rounded-xl border border-primary/10"
                    >
                        <component
                            :is="resolveReportIcon(report.icon)"
                            class="size-5"
                        />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold">{{ report.title }}</h2>
                            <span
                                class="border-border text-muted-foreground rounded-md border px-2 py-0.5 text-xs"
                            >
                                {{ categoryLabel(report.category) }}
                            </span>
                        </div>
                        <p
                            class="text-muted-foreground mt-1 max-w-3xl text-sm leading-6"
                        >
                            {{ report.description }}
                        </p>
                    </div>
                    <ChevronRight
                        class="text-muted-foreground mt-3 size-5 shrink-0 transition-transform group-hover:translate-x-0.5"
                    />
                </Link>
            </div>
            <div v-else class="app-card-body py-16 text-center">
                <BarChart3 class="text-muted-foreground mx-auto size-8" />
                <h2 class="mt-4 font-semibold">Laporan tidak ditemukan</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Ubah kata pencarian atau pilih kategori lain.
                </p>
            </div>
        </section>
    </main>
</template>
