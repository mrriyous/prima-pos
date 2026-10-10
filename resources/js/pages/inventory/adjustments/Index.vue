<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    PackageCheck,
    Plus,
    Search,
} from '@lucide/vue';
import { reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type AdjustmentRow = {
    id: number;
    number: string;
    adjusted_date_formatted: string;
    location_name: string | null;
    location_code: string | null;
    reason_label: string;
    items_count: number;
    status: string;
    status_label: string;
    created_by: string | null;
    created_date_formatted: string;
    created_time_formatted: string;
};

type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    adjustments: {
        data: AdjustmentRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string;
        status?: string;
        from?: string;
        to?: string;
    };
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? 'all',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const statusOptions = [
    { value: 'all', label: 'Semua status' },
    { value: 'draft', label: 'Draft' },
    { value: 'completed', label: 'Selesai' },
];

function applyFilters() {
    router.get(
        '/inventory/adjustments',
        {
            search: filters.search || undefined,
            status: filters.status === 'all' ? undefined : filters.status,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters() {
    filters.search = '';
    filters.status = 'all';
    filters.from = '';
    filters.to = '';
    applyFilters();
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Stock Adjustment', href: '/inventory/adjustments' },
        ],
    },
});
</script>

<template>
    <Head title="Stock Adjustment" />
    <main class="app-page">
        <header
            class="app-page-header flex flex-wrap items-start justify-between gap-4"
        >
            <div>
                <h1 class="app-page-title">Stock Adjustment</h1>
                <p class="text-muted-foreground mt-2 max-w-2xl">
                    Sesuaikan stok dengan hasil hitung fisik dan catat
                    alasannya.
                </p>
            </div>
            <Button as-child>
                <Link href="/inventory/adjustments/create">
                    <Plus class="size-4" />
                    Buat Penyesuaian
                </Link>
            </Button>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 lg:grid-cols-[minmax(220px,1fr)_160px_160px_160px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Label for="adjustment-search" class="sr-only">Cari</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="adjustment-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Nomor, produk, alasan, atau pembuat"
                    />
                </div>
                <div>
                    <Label for="adjustment-status-filter" class="sr-only"
                        >Status</Label
                    >
                    <CustomSelect
                        id="adjustment-status-filter"
                        v-model="filters.status"
                        :options="statusOptions"
                    />
                </div>
                <DatePicker v-model="filters.from" placeholder="Dari tanggal" />
                <DatePicker v-model="filters.to" placeholder="Sampai tanggal" />
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button
                        type="button"
                        size="field"
                        variant="outline"
                        @click="resetFilters"
                    >
                        Reset
                    </Button>
                </div>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full min-w-220 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">
                                Nomor
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Tanggal
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Lokasi
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Alasan
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Jumlah Produk
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Status
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                User
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Dibuat Pada
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in adjustments.data"
                            :key="row.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="`/inventory/adjustments/${row.number}`"
                                    class="text-primary font-semibold hover:underline"
                                >
                                    {{ row.number }}
                                </Link>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                {{ row.adjusted_date_formatted }}
                            </td>
                            <td class="px-5 py-4">
                                <p class="font-medium">
                                    {{ row.location_name ?? '—' }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ row.location_code }}
                                </p>
                            </td>
                            <td class="px-5 py-4">{{ row.reason_label }}</td>
                            <td
                                class="px-5 py-4 text-right font-medium tabular-nums"
                            >
                                {{ row.items_count }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                                    :class="
                                        row.status === 'completed'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : 'border-amber-200 bg-amber-50 text-amber-800'
                                    "
                                >
                                    {{ row.status_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                {{ row.created_by ?? '—' }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <p>{{ row.created_date_formatted }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ row.created_time_formatted }}
                                </p>
                            </td>
                        </tr>
                        <tr v-if="!adjustments.data.length">
                            <td colspan="8" class="px-5 py-16 text-center">
                                <PackageCheck
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Belum ada penyesuaian
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Buat penyesuaian baru untuk menyamakan stok
                                    dengan hasil hitung fisik.
                                </p>
                                <Button as-child class="mt-4">
                                    <Link href="/inventory/adjustments/create">
                                        <Plus class="size-4" />
                                        Buat Penyesuaian
                                    </Link>
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="adjustments.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ adjustments.from }}–{{ adjustments.to }} dari
                    {{ adjustments.total }} dokumen
                </p>
                <div v-if="adjustments.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in adjustments.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4"
                            />
                            <ChevronRight
                                v-else-if="link.label.includes('Next')"
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4"
                            />
                            <ChevronRight v-else class="size-4" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>
    </main>
</template>
