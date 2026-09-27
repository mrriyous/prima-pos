<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    ChevronLeft,
    ChevronRight,
    Search,
} from '@lucide/vue';
import { reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type MovementLine = {
    product: string;
    sku: string;
    unit: string;
    quantity: number;
    base_quantity: number;
    unit_cost: number;
    total_cost: number;
    average_cost_after: number;
    balance_quantity_after: number;
};

type Movement = {
    id: number;
    number: string;
    type: string;
    type_label: string;
    occurred_at: string;
    notes: string | null;
    user: string | null;
    balance_after: number | null;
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

const money = (value: number) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);

const signedMoney = (value: number): string => {
    const formatted = money(Math.abs(value));
    if (value > 0) return `+${formatted}`;
    if (value < 0) return `-${formatted}`;
    return formatted;
};

const qty = (value: number) =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);

function signedQty(value: number): string {
    const formatted = qty(Math.abs(value));
    if (value > 0) return `+${formatted}`;
    if (value < 0) return `-${formatted}`;
    return formatted;
}

function typeClass(type: string): string {
    if (
        type === 'stock_receipt' ||
        type === 'purchase_receipt' ||
        type === 'sale_return' ||
        type === 'sale_void' ||
        type === 'opening_balance'
    ) {
        return 'border-emerald-200 bg-emerald-50 text-emerald-800';
    }
    if (type === 'stock_issue' || type === 'sale') {
        return 'border-red-200 bg-red-50 text-red-700';
    }
    if (type === 'stock_count') {
        return 'border-amber-200 bg-amber-50 text-amber-800';
    }
    return 'border-border bg-muted text-muted-foreground';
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
        <header class="app-page-header">
            <h1 class="app-page-title">Riwayat Mutasi Stok</h1>
            <p class="text-muted-foreground">
                Semua mutasi stok: penerimaan, penjualan, keluar, opname, dan retur.
            </p>
        </header>

        <section class="app-card p-5">
            <form
                class="grid gap-4 lg:grid-cols-[minmax(220px,1fr)_180px_160px_160px_auto] lg:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="movement-search">Cari</Label>
                    <div class="relative">
                        <Search
                            class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                        />
                        <Input
                            id="movement-search"
                            v-model="filters.search"
                            class="pl-10"
                            placeholder="Nomor, produk, SKU, atau catatan"
                        />
                    </div>
                </div>
                <div class="app-form-field">
                    <Label>Tipe</Label>
                    <CustomSelect
                        v-model="filters.type"
                        :options="typeOptions"
                    />
                </div>
                <div class="app-form-field">
                    <Label>Dari tanggal</Label>
                    <DatePicker v-model="filters.from" />
                </div>
                <div class="app-form-field">
                    <Label>Sampai tanggal</Label>
                    <DatePicker v-model="filters.to" />
                </div>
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
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header flex items-center justify-between">
                <div>
                    <h2 class="font-semibold">Daftar mutasi</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ movements.total }} pergerakan ditemukan
                    </p>
                </div>
                <ArrowLeftRight class="text-primary size-5" />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-240 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Waktu</th>
                            <th class="px-5 py-3 text-left">Tipe</th>
                            <th class="px-5 py-3 text-left">Produk</th>
                            <th class="px-5 py-3 text-right">Jumlah</th>
                            <th class="px-5 py-3 text-right">Stok setelah</th>
                            <th class="px-5 py-3 text-right">Nilai</th>
                            <th class="px-5 py-3 text-left">User</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="movement in movements.data"
                            :key="movement.id"
                            class="hover:bg-muted/30 border-t align-top"
                        >
                            <td class="px-5 py-4">
                                <p class="font-medium">
                                    {{ movement.occurred_at }}
                                </p>
                                <p class="text-muted-foreground mt-1 text-xs">
                                    {{ movement.number }}
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex rounded-md border px-2 py-0.5 text-[11px] font-semibold"
                                    :class="typeClass(movement.type)"
                                >
                                    {{ movement.type_label }}
                                </span>
                                <p
                                    v-if="movement.notes"
                                    class="text-muted-foreground mt-2 max-w-45 truncate text-xs"
                                    :title="movement.notes"
                                >
                                    {{ movement.notes }}
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <div
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-${index}`"
                                    :class="index > 0 && 'mt-2'"
                                >
                                    <p class="font-semibold">
                                        {{ line.product }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ line.sku }}
                                    </p>
                                </div>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-qty-${index}`"
                                    class="font-semibold tabular-nums"
                                    :class="[
                                        index > 0 && 'mt-2',
                                        line.base_quantity >= 0
                                            ? 'text-emerald-700'
                                            : 'text-red-600',
                                    ]"
                                >
                                    {{ signedQty(line.quantity) }}
                                    {{ line.unit }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right tabular-nums">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-bal-${index}`"
                                    :class="index > 0 && 'mt-2'"
                                >
                                    {{ qty(line.balance_quantity_after) }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right tabular-nums">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-mav-${index}`"
                                    class="font-semibold"
                                    :class="[
                                        index > 0 && 'mt-2',
                                        line.total_cost >= 0
                                            ? 'text-emerald-700'
                                            : 'text-red-600',
                                    ]"
                                >
                                    {{ signedMoney(line.total_cost) }}
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                {{ movement.user ?? '—' }}
                            </td>
                        </tr>
                        <tr v-if="!movements.data.length">
                            <td colspan="7" class="px-5 py-16 text-center">
                                <ArrowLeftRight
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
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
                v-if="movements.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ movements.from }}–{{ movements.to }} dari
                    {{ movements.total }}
                </p>
                <div class="flex gap-1">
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
