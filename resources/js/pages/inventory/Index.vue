<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Boxes,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Download,
    EllipsisVertical,
    History,
    Hourglass,
    PackageMinus,
    PackagePlus,
    PackageX,
    Search,
    Wallet,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import AdjustStockModal from '@/components/modal/Inventory/AdjustStockModal.vue';
import IssueStockModal from '@/components/modal/Inventory/IssueStockModal.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { InventoryProductOption } from '@/services/api/inventory';

type StockStatus = 'ok' | 'low' | 'out' | 'inactive';
type Balance = {
    id: number;
    product_id: number;
    product: string;
    sku: string;
    category: string;
    category_code: string | null;
    quantity_label: string;
    minimum_stock_label: string;
    stock_status: StockStatus;
    stock_status_label: string;
    average_cost_label: string;
    stock_value_label: string;
    movements_url: string;
    product_option: InventoryProductOption;
};
type LinkItem = { url: string | null; label: string; active: boolean };
type SortKey = 'product' | 'quantity' | 'stock_value';
type Filters = {
    search: string | null;
    category: string | null;
    status: string;
    sort: SortKey;
    direction: 'asc' | 'desc';
    per_page: number;
};

const props = defineProps<{
    balances: {
        data: Balance[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: Filters;
    stats: {
        product_count: number;
        total_value_label: string;
        low_stock_count: number;
        out_of_stock_count: number;
    };
    statusTabs: Array<{ value: string; label: string; count: number }>;
    categories: Array<{ id: number; option_label: string }>;
    perPageOptions: number[];
    idleDays: number;
    can: { create_receiving: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Stok Produk', href: '/inventory' },
        ],
    },
});

const filters = reactive({
    search: props.filters.search ?? '',
    category: props.filters.category ?? 'all',
    perPage: String(props.filters.per_page),
});

const categoryOptions = computed(() => [
    { value: 'all', label: 'Semua kategori' },
    { value: 'none', label: 'Tanpa kategori' },
    ...props.categories.map((category) => ({
        value: String(category.id),
        label: category.option_label,
    })),
]);
const perPageOptions = computed(() =>
    props.perPageOptions.map((option) => ({
        value: String(option),
        label: String(option),
    })),
);
const isFiltered = computed(
    () => Boolean(props.filters.search) || props.filters.category !== null,
);
const exportUrl = computed(() =>
    urlWith('/inventory/export', { ...listQuery({}), per_page: undefined }),
);
const emptyMessage = computed(() => {
    if (isFiltered.value) return 'Produk tidak ditemukan';
    switch (props.filters.status) {
        case 'low':
            return 'Tidak ada stok menipis';
        case 'out':
            return 'Tidak ada stok habis';
        case 'idle':
            return 'Semua produk terjual dalam periode ini';
        default:
            return 'Belum ada saldo stok';
    }
});

const statusChipClass: Record<StockStatus, string> = {
    ok: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    low: 'border-amber-200 bg-amber-50 text-amber-800',
    out: 'border-red-200 bg-red-50 text-red-700',
    inactive: 'border-slate-200 bg-slate-100 text-slate-600',
};
const rowClass: Record<StockStatus, string> = {
    ok: 'hover:bg-muted/30',
    low: 'bg-amber-50/40 hover:bg-amber-50/80',
    out: 'bg-red-50/50 hover:bg-red-50',
    inactive: 'hover:bg-muted/30',
};

const page = usePage();
const issueOpen = ref(false);
const adjustOpen = ref(false);
const issueProduct = ref<InventoryProductOption | null>(null);
const adjustProduct = ref<InventoryProductOption | null>(null);

watch(issueOpen, (open) => {
    if (!open) clearPanel('issue');
});
watch(adjustOpen, (open) => {
    if (!open) clearPanel('opname');
});
watch(
    () => page.url,
    () => syncPanel(),
    { immediate: true },
);

function listQuery(
    overrides: Partial<Record<keyof Filters, string>>,
): Record<string, string | undefined> {
    const query = {
        search: props.filters.search ?? '',
        category: props.filters.category ?? 'all',
        status: props.filters.status,
        sort: props.filters.sort,
        direction: props.filters.direction,
        per_page: String(props.filters.per_page),
        ...overrides,
    };

    return {
        search: query.search || undefined,
        category: query.category === 'all' ? undefined : query.category,
        status: query.status === 'all' ? undefined : query.status,
        sort: query.sort === 'product' ? undefined : query.sort,
        direction: query.direction === 'asc' ? undefined : query.direction,
        per_page:
            query.per_page === String(props.perPageOptions[0])
                ? undefined
                : query.per_page,
    };
}

function visit(
    overrides: Partial<Record<keyof Filters, string>>,
    panel?: string,
): void {
    router.get(
        '/inventory',
        { ...listQuery(overrides), panel },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function applyFilters(): void {
    visit(
        { search: filters.search, category: filters.category },
        currentPanel(),
    );
}
function resetFilters(): void {
    filters.search = '';
    filters.category = 'all';
    visit({ search: '', category: 'all' });
}
function changePerPage(value: string): void {
    filters.perPage = value;
    visit({ per_page: value });
}
function sortBy(key: SortKey): void {
    const direction =
        props.filters.sort === key
            ? props.filters.direction === 'asc'
                ? 'desc'
                : 'asc'
            : key === 'product'
              ? 'asc'
              : 'desc';
    visit({ sort: key, direction });
}
function ariaSort(key: SortKey): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== key) return 'none';
    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}
function statusHref(status: string): string {
    return urlWith('/inventory', listQuery({ status }));
}
function urlWith(
    path: string,
    query: Record<string, string | undefined>,
): string {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
        if (value !== undefined) params.set(key, value);
    }
    const search = params.toString();
    return search ? `${path}?${search}` : path;
}

function currentPanel(): string | undefined {
    return (
        new URL(page.url, 'http://localhost').searchParams.get('panel') ??
        undefined
    );
}
function clearPanel(panel: string): void {
    if (currentPanel() === panel) visit({});
}
function rememberPanel(panel: 'issue' | 'opname'): void {
    if (currentPanel() !== panel) visit({}, panel);
}
function syncPanel(): void {
    const panel = currentPanel();
    if (panel === 'issue' && !issueOpen.value) issueProduct.value = null;
    if (panel === 'opname' && !adjustOpen.value) adjustProduct.value = null;
    issueOpen.value = panel === 'issue';
    adjustOpen.value = panel === 'opname';
}
function openIssue(product?: InventoryProductOption): void {
    issueProduct.value = product ?? null;
    issueOpen.value = true;
    rememberPanel('issue');
}
function openAdjust(product?: InventoryProductOption): void {
    adjustProduct.value = product ?? null;
    adjustOpen.value = true;
    rememberPanel('opname');
}

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}
</script>

<template>
    <Head title="Stok Produk" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="min-w-0">
                <h1 class="app-page-title">Stok Produk</h1>
                <p class="text-muted-foreground mt-2 max-w-2xl">
                    Pantau saldo, nilai persediaan, dan produk yang perlu
                    tindakan di lokasi ini.
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="field"
                    @click="openIssue()"
                >
                    <PackageMinus class="size-4" />
                    Stok keluar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="field"
                    @click="openAdjust()"
                >
                    <ClipboardCheck class="size-4" />
                    Stok opname
                </Button>
                <Button v-if="can.create_receiving" as-child size="field">
                    <Link href="/stock-receivings/create">
                        <PackagePlus class="size-4" />
                        Penerimaan stok
                    </Link>
                </Button>
            </div>
        </header>

        <div
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)]"
        >
            <div class="app-card flex items-start gap-4 p-5">
                <span
                    class="bg-accent text-primary flex size-11 shrink-0 items-center justify-center rounded-xl"
                >
                    <Boxes class="size-5" />
                </span>
                <div class="min-w-0">
                    <p class="text-muted-foreground text-sm">Total Produk</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ stats.product_count }}
                    </p>
                    <p class="text-muted-foreground mt-1 text-xs">
                        Produk tercatat di sistem
                    </p>
                </div>
            </div>
            <div class="app-card flex items-start gap-4 p-5">
                <span
                    class="bg-accent text-primary flex size-11 shrink-0 items-center justify-center rounded-xl"
                >
                    <Wallet class="size-5" />
                </span>
                <div class="min-w-0">
                    <p class="text-muted-foreground text-sm">
                        Nilai Persediaan
                    </p>
                    <p
                        class="mt-1 text-xl leading-tight font-semibold wrap-break-word tabular-nums 2xl:text-2xl"
                        :title="stats.total_value_label"
                    >
                        {{ stats.total_value_label }}
                    </p>
                    <p class="text-muted-foreground mt-1 text-xs">
                        Berdasarkan modal rata-rata (MAV)
                    </p>
                </div>
            </div>
            <Link
                :href="statusHref('low')"
                preserve-scroll
                class="app-card focus-visible:ring-ring/50 flex items-start gap-4 p-5 outline-none focus-visible:ring-[3px]"
                :class="props.filters.status === 'low' && 'border-amber-300'"
            >
                <span
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600"
                >
                    <AlertTriangle class="size-5" />
                </span>
                <div class="min-w-0">
                    <p class="text-muted-foreground text-sm">Stok Menipis</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ stats.low_stock_count }}
                    </p>
                    <p class="text-muted-foreground mt-1 text-xs">
                        Di bawah stok minimum
                    </p>
                </div>
            </Link>
            <Link
                :href="statusHref('out')"
                preserve-scroll
                class="app-card focus-visible:ring-ring/50 flex items-start gap-4 p-5 outline-none focus-visible:ring-[3px]"
                :class="props.filters.status === 'out' && 'border-red-300'"
            >
                <span
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-600"
                >
                    <PackageX class="size-5" />
                </span>
                <div class="min-w-0">
                    <p class="text-muted-foreground text-sm">Stok Habis</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ stats.out_of_stock_count }}
                    </p>
                    <p class="text-muted-foreground mt-1 text-xs">
                        Perlu segera restock
                    </p>
                </div>
            </Link>
        </div>

        <section class="app-card overflow-hidden">
            <div
                class="flex flex-col gap-3 border-b px-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <nav
                    class="-mb-px flex gap-6 overflow-x-auto"
                    aria-label="Status stok"
                >
                    <Link
                        v-for="tab in statusTabs"
                        :key="tab.value"
                        :href="statusHref(tab.value)"
                        preserve-scroll
                        preserve-state
                        :aria-current="
                            props.filters.status === tab.value
                                ? 'page'
                                : undefined
                        "
                        class="focus-visible:ring-ring/50 flex h-13 shrink-0 items-center gap-2 border-b-2 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-[3px]"
                        :class="
                            props.filters.status === tab.value
                                ? 'border-primary text-primary'
                                : 'text-muted-foreground hover:text-foreground border-transparent'
                        "
                    >
                        {{ tab.label }}
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
                            :class="
                                props.filters.status === tab.value
                                    ? 'bg-primary/10 text-primary'
                                    : 'bg-muted text-muted-foreground'
                            "
                            >{{ tab.count }}</span
                        >
                    </Link>
                </nav>
                <Button
                    as-child
                    variant="outline"
                    size="sm"
                    class="mb-3 self-start sm:mb-0 sm:self-center"
                >
                    <a :href="exportUrl" download>
                        <Download class="size-4" />
                        Ekspor CSV
                    </a>
                </Button>
            </div>

            <form
                class="app-card-header grid gap-3 md:grid-cols-[minmax(220px,1fr)_240px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Label for="inventory-search" class="sr-only">Cari</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="inventory-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Cari nama produk, SKU, atau barcode"
                    />
                </div>
                <div>
                    <Label for="category-filter" class="sr-only"
                        >Kategori</Label
                    >
                    <CustomSelect
                        id="category-filter"
                        v-model="filters.category"
                        :options="categoryOptions"
                    />
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button
                        type="button"
                        size="field"
                        variant="outline"
                        @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>

            <div
                v-if="props.filters.status === 'idle'"
                class="bg-muted/40 text-muted-foreground flex items-start gap-2 border-b px-5 py-3 text-sm"
            >
                <Hourglass class="mt-0.5 size-4 shrink-0" />
                <p>
                    Produk yang masih punya stok tetapi tidak terjual dalam
                    {{ idleDays }} hari terakhir. Modal tertahan di sini;
                    pertimbangkan promo, bundling, atau retur ke pemasok.
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-240 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th
                                class="px-5 py-1.5 text-left"
                                :aria-sort="ariaSort('product')"
                            >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="-ml-3 font-medium"
                                    @click="sortBy('product')"
                                >
                                    Produk
                                    <ArrowUp
                                        v-if="
                                            ariaSort('product') === 'ascending'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            ariaSort('product') === 'descending'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3.5 opacity-50"
                                    />
                                </Button>
                            </th>
                            <th class="px-5 py-2.5 text-left font-medium">
                                Kategori
                            </th>
                            <th
                                class="px-5 py-1.5 text-left"
                                :aria-sort="ariaSort('quantity')"
                            >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="-ml-3 font-medium"
                                    @click="sortBy('quantity')"
                                >
                                    Stok
                                    <ArrowUp
                                        v-if="
                                            ariaSort('quantity') === 'ascending'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            ariaSort('quantity') ===
                                            'descending'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3.5 opacity-50"
                                    />
                                </Button>
                            </th>
                            <th class="px-5 py-2.5 text-left font-medium">
                                Status
                            </th>
                            <th class="px-5 py-2.5 text-right font-medium">
                                MAV/unit
                            </th>
                            <th
                                class="px-5 py-1.5 text-right"
                                :aria-sort="ariaSort('stock_value')"
                            >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="-mr-3 font-medium"
                                    @click="sortBy('stock_value')"
                                >
                                    Nilai stok
                                    <ArrowUp
                                        v-if="
                                            ariaSort('stock_value') ===
                                            'ascending'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowDown
                                        v-else-if="
                                            ariaSort('stock_value') ===
                                            'descending'
                                        "
                                        class="size-3.5"
                                    />
                                    <ArrowUpDown
                                        v-else
                                        class="size-3.5 opacity-50"
                                    />
                                </Button>
                            </th>
                            <th class="w-16 px-5 py-2.5 text-right font-medium">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in balances.data"
                            :key="row.id"
                            class="border-t transition-colors"
                            :class="rowClass[row.stock_status]"
                        >
                            <td class="px-5 py-3">
                                <p class="font-semibold">{{ row.product }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ row.sku }}
                                </p>
                            </td>
                            <td class="px-5 py-3">
                                <span
                                    class="bg-muted text-foreground/80 inline-flex max-w-48 items-center gap-1.5 truncate rounded-md px-2 py-0.5 text-xs font-medium"
                                >
                                    <span
                                        v-if="row.category_code"
                                        class="text-muted-foreground font-semibold"
                                        >{{ row.category_code }}</span
                                    >
                                    {{ row.category }}
                                </span>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <p class="font-semibold tabular-nums">
                                    {{ row.quantity_label }}
                                </p>
                                <p
                                    class="text-muted-foreground text-xs tabular-nums"
                                >
                                    {{ row.minimum_stock_label }}
                                </p>
                            </td>
                            <td class="px-5 py-3">
                                <span
                                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="statusChipClass[row.stock_status]"
                                >
                                    {{ row.stock_status_label }}
                                </span>
                            </td>
                            <td
                                class="px-5 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ row.average_cost_label }}
                            </td>
                            <td
                                class="px-5 py-3 text-right font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ row.stock_value_label }}
                            </td>
                            <td class="px-5 py-2">
                                <div class="flex justify-end">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                :aria-label="`Aksi untuk ${row.product}`"
                                            >
                                                <EllipsisVertical />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="end"
                                            class="w-48 rounded-lg"
                                        >
                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="row.movements_url"
                                                    class="cursor-pointer"
                                                >
                                                    <History />
                                                    Riwayat mutasi
                                                </Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="
                                                    openAdjust(
                                                        row.product_option,
                                                    )
                                                "
                                            >
                                                <ClipboardCheck />
                                                Stok opname
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="
                                                    openIssue(
                                                        row.product_option,
                                                    )
                                                "
                                            >
                                                <PackageMinus />
                                                Stok keluar
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!balances.data.length">
                            <td colspan="7" class="px-5 py-16 text-center">
                                <Boxes
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <p class="mt-3 font-semibold">
                                    {{ emptyMessage }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="balances.total"
                class="flex flex-col gap-3 border-t px-5 py-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-3">
                    <Label for="inventory-per-page" class="sr-only"
                        >Baris per halaman</Label
                    >
                    <CustomSelect
                        id="inventory-per-page"
                        :model-value="filters.perPage"
                        :options="perPageOptions"
                        class="w-24"
                        @update:model-value="changePerPage"
                    />
                    <p class="text-muted-foreground text-sm">
                        Menampilkan {{ balances.from }}–{{ balances.to }} dari
                        {{ balances.total }} produk
                    </p>
                </div>
                <div v-if="balances.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in balances.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        :class="
                            link.active &&
                            'border-primary bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground'
                        "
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
                            <ChevronRight
                                v-else-if="isNextLink(link.label)"
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>

        <IssueStockModal
            v-model:open="issueOpen"
            :initial-product="issueProduct"
        />
        <AdjustStockModal
            v-model:open="adjustOpen"
            :initial-product="adjustProduct"
        />
    </main>
</template>
