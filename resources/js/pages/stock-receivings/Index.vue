<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    PackagePlus,
    Plus,
    Search,
} from '@lucide/vue';
import { reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type ReceivingRow = {
    id: number;
    number: string;
    received_at: string;
    recorded_at: string;
    branch: string;
    reason_label: string;
    supplier_name: string | null;
    items_count: number;
    status: string;
    status_label: string;
    created_by: string;
};

type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    receivings: {
        data: ReceivingRow[];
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
    can: { create: boolean };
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
        '/stock-receivings',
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
            { title: 'Penerimaan Stok', href: '/stock-receivings' },
        ],
    },
});
</script>

<template>
    <Head title="Penerimaan Stok" />
    <main class="app-page">
        <header
            class="app-page-header flex flex-wrap items-start justify-between gap-4"
        >
            <div>
                <h1 class="app-page-title">Penerimaan Stok</h1>
                <p class="text-muted-foreground">
                    Catat penerimaan banyak produk sekaligus dan selesaikan
                    untuk menambah stok.
                </p>
            </div>
            <Button v-if="can.create" as-child>
                <Link href="/stock-receivings/create">
                    <Plus class="size-4" />
                    Buat Penerimaan
                </Link>
            </Button>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 lg:grid-cols-[minmax(220px,1fr)_160px_160px_160px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Label for="receiving-search" class="sr-only">Cari</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="receiving-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Nomor, produk, atau pembuat"
                    />
                </div>
                <div>
                    <Label for="receiving-status-filter" class="sr-only"
                        >Status</Label
                    >
                    <CustomSelect
                        id="receiving-status-filter"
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
                            <th class="px-5 py-3 text-left">Nomor</th>
                            <th class="px-5 py-3 text-left">Tanggal</th>
                            <th class="px-5 py-3 text-left">Cabang</th>
                            <th class="px-5 py-3 text-left">Alasan</th>
                            <th class="px-5 py-3 text-right">Produk</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-left">Dibuat oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in receivings.data"
                            :key="row.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="
                                        row.status === 'draft'
                                            ? `/stock-receivings/${row.id}/edit`
                                            : `/stock-receivings/${row.id}`
                                    "
                                    class="text-primary font-semibold hover:underline"
                                >
                                    {{ row.number }}
                                </Link>
                            </td>
                            <td class="px-5 py-4">
                                <p>{{ row.received_at }}</p>
                                <p class="text-muted-foreground mt-1 text-xs">
                                    {{ row.recorded_at }}
                                </p>
                            </td>
                            <td class="px-5 py-4">{{ row.branch }}</td>
                            <td class="px-5 py-4">
                                <p>{{ row.reason_label }}</p>
                                <p
                                    v-if="row.supplier_name"
                                    class="text-muted-foreground mt-1 text-xs"
                                >
                                    {{ row.supplier_name }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right font-medium">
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
                            <td class="px-5 py-4">{{ row.created_by }}</td>
                        </tr>
                        <tr v-if="!receivings.data.length">
                            <td colspan="7" class="px-5 py-16 text-center">
                                <PackagePlus
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Belum ada penerimaan
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Buat penerimaan baru untuk menambah stok
                                    banyak produk sekaligus.
                                </p>
                                <Button v-if="can.create" as-child class="mt-4">
                                    <Link href="/stock-receivings/create">
                                        <Plus class="size-4" />
                                        Buat Penerimaan
                                    </Link>
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="receivings.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ receivings.from }}–{{ receivings.to }} dari
                    {{ receivings.total }} dokumen
                </p>
                <div v-if="receivings.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in receivings.links"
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
