<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Boxes,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    ClipboardCheck,
    Package,
    PackageMinus,
    PackagePlus,
    RotateCcw,
    Scale,
    Search,
    ShoppingCart,
    SlidersHorizontal,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import {
    DateRangePicker,
    type DateRangeValue,
} from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type MovementLine = {
    product: string;
    sku: string;
    base_quantity: number;
    quantity_label: string;
    balance_quantity_after_label: string;
    total_cost: number;
    total_cost_label: string;
};

type Movement = {
    id: number;
    number: string;
    type: string;
    type_label: string;
    occurred_date_formatted: string;
    occurred_time_formatted: string;
    notes: string | null;
    user: string | null;
    reference_number: string | null;
    reference_url: string | null;
    lines: MovementLine[];
};

type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    movements: {
        data: Movement[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string;
        type?: string;
        from?: string;
        to?: string;
    };
    typeOptions: Array<{ value: string; label: string }>;
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    type: props.filters.type ?? 'all',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});
const dateRange = computed<DateRangeValue>({
    get: () => ({ from: filters.from, to: filters.to }),
    set: (value) => {
        filters.from = value.from;
        filters.to = value.to;
    },
});

const typeIcons: Record<string, Component> = {
    stock_receipt: PackagePlus,
    purchase_receipt: PackagePlus,
    stock_issue: PackageMinus,
    stock_opname: ClipboardCheck,
    stock_adjustment: SlidersHorizontal,
    sale: ShoppingCart,
    sale_return: RotateCcw,
    sale_void: RotateCcw,
    opening_balance: Boxes,
    cost_correction: Scale,
};

const typeClasses: Record<string, string> = {
    stock_receipt: 'text-sky-700',
    purchase_receipt: 'text-sky-700',
    stock_issue: 'text-red-600',
    stock_opname: 'text-amber-700',
    stock_adjustment: 'text-indigo-600',
    sale: 'text-red-600',
    sale_return: 'text-violet-700',
    sale_void: 'text-violet-700',
    opening_balance: 'text-emerald-700',
    cost_correction: 'text-orange-700',
};

function trendClass(value: number): string {
    if (value > 0) return 'text-emerald-700';
    if (value < 0) return 'text-red-600';
    return 'text-muted-foreground';
}

function trendIcon(value: number): Component | null {
    if (value > 0) return ChevronUp;
    if (value < 0) return ChevronDown;
    return null;
}

function applyFilters(): void {
    router.get(
        '/inventory/movements',
        {
            search: filters.search || undefined,
            type: filters.type === 'all' ? undefined : filters.type,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters(): void {
    filters.search = '';
    filters.type = 'all';
    filters.from = '';
    filters.to = '';
    applyFilters();
}

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Riwayat Mutasi Stok', href: '/inventory/movements' },
        ],
    },
});
</script>

<template>
    <Head title="Riwayat Mutasi Stok" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Riwayat Mutasi Stok</h1>
                <p class="text-muted-foreground mt-2">
                    Semua pergerakan stok: penerimaan, penjualan, keluar,
                    opname, dan retur.
                </p>
            </div>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(260px,1fr)_190px_minmax(280px,1fr)_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Label for="movement-search" class="sr-only">Cari</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="movement-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Cari produk, SKU, nomor, atau catatan"
                    />
                </div>
                <div>
                    <Label for="movement-type-filter" class="sr-only"
                        >Tipe</Label
                    >
                    <CustomSelect
                        id="movement-type-filter"
                        v-model="filters.type"
                        :options="typeOptions"
                    />
                </div>
                <DateRangePicker
                    v-model="dateRange"
                    placeholder="Dari tanggal — Sampai tanggal"
                />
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
                <table class="w-full min-w-320 text-xs">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="w-40 px-5 py-2.5 text-left font-medium">
                                #
                            </th>
                            <th class="px-3 py-2.5 text-left font-medium">
                                Produk
                            </th>
                            <th class="w-32 px-3 py-2.5 text-left font-medium">
                                Aksi
                            </th>
                            <th class="w-28 px-3 py-2.5 text-left font-medium">
                                Stok
                            </th>
                            <th class="w-28 px-3 py-2.5 text-left font-medium">
                                Stok Setelah
                            </th>
                            <th
                                class="w-32 px-3 py-2.5 text-right font-medium"
                            >
                                Nilai
                            </th>
                            <th class="w-40 px-3 py-2.5 text-left font-medium">
                                Referensi
                            </th>
                            <th class="w-32 px-3 py-2.5 text-left font-medium">
                                User
                            </th>
                            <th class="w-28 px-5 py-2.5 text-left font-medium">
                                Tanggal & Waktu
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="movement in movements.data"
                            :key="movement.id"
                            class="hover:bg-muted/20 border-t align-middle transition-colors"
                        >
                            <td
                                class="px-5 py-2 font-medium whitespace-nowrap"
                            >
                                {{ movement.number }}
                            </td>
                            <td class="px-3 py-2">
                                <div
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-${index}`"
                                    class="flex h-8 items-center gap-2.5"
                                    :class="index > 0 && 'mt-2'"
                                >
                                    <span
                                        class="bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-md border"
                                    >
                                        <Package class="size-3.5" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold">
                                            {{ line.product }}
                                        </p>
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ line.sku }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    class="inline-flex items-center gap-1.5 font-semibold whitespace-nowrap"
                                    :class="
                                        typeClasses[movement.type] ??
                                        'text-muted-foreground'
                                    "
                                >
                                    <component
                                        :is="
                                            typeIcons[movement.type] ??
                                            ArrowLeftRight
                                        "
                                        class="size-3.5"
                                    />
                                    {{ movement.type_label }}
                                </span>
                            </td>
                            <td class="px-3 py-2">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-qty-${index}`"
                                    class="flex h-8 items-center gap-1 font-semibold whitespace-nowrap tabular-nums"
                                    :class="[
                                        index > 0 && 'mt-2',
                                        trendClass(line.base_quantity),
                                    ]"
                                >
                                    <component
                                        :is="trendIcon(line.base_quantity)"
                                        v-if="trendIcon(line.base_quantity)"
                                        class="size-3.5 shrink-0"
                                    />
                                    {{ line.quantity_label }}
                                </p>
                            </td>
                            <td class="px-3 py-2">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-bal-${index}`"
                                    class="flex h-8 items-center font-medium whitespace-nowrap tabular-nums"
                                    :class="index > 0 && 'mt-2'"
                                >
                                    {{ line.balance_quantity_after_label }}
                                </p>
                            </td>
                            <td class="px-3 py-2">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-val-${index}`"
                                    class="flex h-8 items-center justify-end gap-1 font-semibold whitespace-nowrap tabular-nums"
                                    :class="[
                                        index > 0 && 'mt-2',
                                        trendClass(line.total_cost),
                                    ]"
                                >
                                    <component
                                        :is="trendIcon(line.total_cost)"
                                        v-if="trendIcon(line.total_cost)"
                                        class="size-3.5 shrink-0"
                                    />
                                    {{ line.total_cost_label }}
                                </p>
                            </td>
                            <td class="px-3 py-2">
                                <Link
                                    v-if="movement.reference_url"
                                    :href="movement.reference_url"
                                    class="text-primary block max-w-40 truncate font-medium hover:underline"
                                    :title="movement.reference_number ?? ''"
                                >
                                    {{ movement.reference_number }}
                                </Link>
                                <template v-else>
                                    <p class="text-muted-foreground">—</p>
                                    <p
                                        v-if="movement.notes"
                                        class="text-muted-foreground mt-0.5 max-w-40 truncate"
                                        :title="movement.notes"
                                    >
                                        {{ movement.notes }}
                                    </p>
                                </template>
                            </td>
                            <td class="px-3 py-2 font-medium">
                                {{ movement.user ?? '—' }}
                            </td>
                            <td class="px-5 py-2 whitespace-nowrap">
                                <p class="font-medium">
                                    {{ movement.occurred_date_formatted }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ movement.occurred_time_formatted }}
                                </p>
                            </td>
                        </tr>
                        <tr v-if="!movements.data.length">
                            <td colspan="9" class="px-5 py-16 text-center">
                                <ArrowLeftRight
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 text-sm font-semibold">
                                    Pergerakan tidak ditemukan
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah filter atau selesaikan penerimaan /
                                    transaksi kasir.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="movements.total"
                class="flex flex-col gap-3 border-t px-5 py-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ movements.from }}–{{ movements.to }} dari
                    {{ movements.total }} mutasi stok
                </p>
                <div v-if="movements.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in movements.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        :class="link.active && 'border-primary text-primary'"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4"
                            />
                            <ChevronRight
                                v-else-if="isNextLink(link.label)"
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft
                                v-if="isPrevLink(link.label)"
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
