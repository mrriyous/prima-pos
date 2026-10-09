<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Boxes,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Copy,
    EllipsisVertical,
    Package,
    PackageMinus,
    PackagePlus,
    RotateCcw,
    Scale,
    Search,
    ShoppingCart,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, reactive } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import {
    DateRangePicker,
    type DateRangeValue,
} from '@/components/ui/date-picker';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
    sale: ShoppingCart,
    sale_return: RotateCcw,
    sale_void: RotateCcw,
    opening_balance: Boxes,
    cost_correction: Scale,
};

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
    if (type === 'stock_receipt' || type === 'purchase_receipt') {
        return 'border-sky-200 bg-sky-50 text-sky-700';
    }
    if (type === 'opening_balance') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-800';
    }
    if (type === 'stock_issue' || type === 'sale') {
        return 'border-red-200 bg-red-50 text-red-700';
    }
    if (type === 'stock_opname') {
        return 'border-amber-200 bg-amber-50 text-amber-800';
    }
    if (type === 'sale_return' || type === 'sale_void') {
        return 'border-violet-200 bg-violet-50 text-violet-700';
    }
    if (type === 'cost_correction') {
        return 'border-orange-200 bg-orange-50 text-orange-700';
    }
    return 'border-border bg-muted text-muted-foreground';
}

function movementIcon(type: string): Component {
    return typeIcons[type] ?? ArrowLeftRight;
}

function valueClass(value: number): string {
    if (value > 0) return 'bg-emerald-50 text-emerald-700';
    if (value < 0) return 'bg-red-50 text-red-600';
    return 'bg-muted text-muted-foreground';
}

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
}

async function copyNumber(movement: Movement): Promise<void> {
    try {
        await navigator.clipboard.writeText(movement.number);
        toast.success('Nomor mutasi disalin');
    } catch {
        toast.error('Nomor mutasi gagal disalin');
    }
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
                <table class="w-full min-w-320 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="w-42 px-5 py-3 text-left font-medium">
                                Tanggal & waktu
                            </th>
                            <th class="w-42 px-4 py-3 text-left font-medium">
                                Tipe
                            </th>
                            <th class="px-4 py-3 text-left font-medium">
                                Produk
                            </th>
                            <th class="w-36 px-4 py-3 text-left font-medium">
                                Perubahan
                            </th>
                            <th class="w-30 px-4 py-3 text-left font-medium">
                                Stok setelah
                            </th>
                            <th class="w-40 px-4 py-3 text-left font-medium">
                                Nilai
                            </th>
                            <th class="w-62 px-4 py-3 text-left font-medium">
                                Referensi
                            </th>
                            <th class="w-46 px-4 py-3 text-left font-medium">
                                User
                            </th>
                            <th class="w-16 px-5 py-3 text-right font-medium">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="movement in movements.data"
                            :key="movement.id"
                            class="hover:bg-muted/20 border-t align-middle transition-colors"
                        >
                            <td class="px-5 py-3.5">
                                <p class="font-semibold whitespace-nowrap">
                                    {{ movement.occurred_at }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs font-semibold whitespace-nowrap"
                                    :class="typeClass(movement.type)"
                                >
                                    <component
                                        :is="movementIcon(movement.type)"
                                        class="size-3.5"
                                    />
                                    {{ movement.type_label }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5">
                                <div
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-${index}`"
                                    class="flex items-center gap-3"
                                    :class="index > 0 && 'mt-3 border-t pt-3'"
                                >
                                    <span
                                        class="bg-muted text-muted-foreground flex size-9 shrink-0 items-center justify-center rounded-lg border"
                                    >
                                        <Package class="size-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold">
                                            {{ line.product }}
                                        </p>
                                        <p
                                            class="text-muted-foreground mt-0.5 text-xs"
                                        >
                                            {{ line.sku }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3.5">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-qty-${index}`"
                                    class="w-fit rounded-md px-2.5 py-1.5 font-semibold whitespace-nowrap tabular-nums"
                                    :class="[
                                        index > 0 && 'mt-3',
                                        valueClass(line.base_quantity),
                                    ]"
                                >
                                    {{ signedQty(line.quantity) }}
                                    {{ line.unit }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5 tabular-nums">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-bal-${index}`"
                                    class="font-medium"
                                    :class="index > 0 && 'mt-5'"
                                >
                                    {{ qty(line.balance_quantity_after) }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5 tabular-nums">
                                <p
                                    v-for="(line, index) in movement.lines"
                                    :key="`${movement.id}-mav-${index}`"
                                    class="w-fit rounded-md px-2.5 py-1.5 font-semibold whitespace-nowrap"
                                    :class="[
                                        index > 0 && 'mt-3',
                                        valueClass(line.total_cost),
                                    ]"
                                >
                                    {{ signedMoney(line.total_cost) }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5">
                                <p class="font-medium whitespace-nowrap">
                                    {{ movement.number }}
                                </p>
                                <p
                                    v-if="movement.notes"
                                    class="text-muted-foreground mt-1 max-w-58 truncate text-xs"
                                    :title="movement.notes"
                                >
                                    {{ movement.notes }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5">
                                <div
                                    v-if="movement.user"
                                    class="flex items-center gap-2.5"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                                    >
                                        {{ initials(movement.user) }}
                                    </span>
                                    <span class="font-medium whitespace-nowrap">
                                        {{ movement.user }}
                                    </span>
                                </div>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex justify-end">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon-sm"
                                                :aria-label="`Aksi untuk ${movement.number}`"
                                            >
                                                <EllipsisVertical />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="end"
                                            class="w-44 rounded-lg"
                                        >
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="copyNumber(movement)"
                                            >
                                                <Copy />
                                                Salin nomor
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!movements.data.length">
                            <td colspan="9" class="px-5 py-16 text-center">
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
