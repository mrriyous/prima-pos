<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Boxes,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    PackageMinus,
    PackagePlus,
    Search,
    TrendingUp,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import CustomSelect from '@/components/CustomSelect.vue';
import InputError from '@/components/InputError.vue';
import ProductSearchCombobox from '@/components/ProductSearchCombobox.vue';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { InventoryProductOption } from '@/services/api/inventory';

type Balance = {
    id: number;
    product_id: number;
    product: string;
    sku: string;
    location: string;
    quantity: number;
    unit: string;
    average_cost: number;
    stock_value: number;
    minimum_stock: number;
    is_low_stock: boolean;
    product_option: InventoryProductOption;
};
type Transaction = {
    id: number;
    number: string;
    type: string;
    type_label: string;
    occurred_at: string;
    notes: string | null;
    lines: Array<{
        product: string;
        unit: string;
        quantity: number;
        base_quantity: number;
        unit_cost: number;
        average_cost_after: number;
    }>;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    balances: {
        data: Balance[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string; stock?: string };
    stats: {
        product_count: number;
        total_value: number;
        low_stock_count: number;
    };
    transactions: Transaction[];
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    stock: props.filters.stock ?? 'all',
});
const stockOptions = [
    { value: 'all', label: 'Semua stok' },
    { value: 'low', label: 'Stok menipis' },
    { value: 'out', label: 'Stok habis' },
];

const receiveOpen = ref(false);
const issueOpen = ref(false);
const adjustOpen = ref(false);
const receiveProduct = ref<InventoryProductOption | null>(null);
const issueProduct = ref<InventoryProductOption | null>(null);
const adjustProduct = ref<InventoryProductOption | null>(null);
const receiveUnitId = ref('');
const issueUnitId = ref('');

const receiveForm = useForm({
    product_unit_id: 0,
    quantity: undefined as number | undefined,
    unit_cost: null as number | null,
    notes: '',
});
const issueForm = useForm({
    product_unit_id: 0,
    quantity: undefined as number | undefined,
    notes: '',
});
const adjustForm = useForm({
    product_id: 0,
    counted_quantity: undefined as number | undefined,
    reason: '',
});

const receiveUnit = computed(() =>
    unitById(receiveProduct.value, receiveUnitId.value),
);
const issueUnit = computed(() =>
    unitById(issueProduct.value, issueUnitId.value),
);
const receiveBaseQuantity = computed(() =>
    convertedQuantity(
        receiveForm.quantity,
        receiveUnit.value?.conversion_quantity,
    ),
);
const issueBaseQuantity = computed(() =>
    convertedQuantity(issueForm.quantity, issueUnit.value?.conversion_quantity),
);
const issueAvailable = computed(() => {
    if (!issueProduct.value || !issueUnit.value) return 0;
    return issueProduct.value.stock / issueUnit.value.conversion_quantity;
});

watch(receiveProduct, (product) => {
    receiveUnitId.value = product ? defaultUnitId(product, 'in') : '';
});
watch(issueProduct, (product) => {
    issueUnitId.value = product ? defaultUnitId(product, 'out') : '';
});
watch(adjustProduct, (product) => {
    adjustForm.counted_quantity = product ? product.stock : undefined;
});
watch(receiveOpen, (open) => {
    if (!open) resetReceive();
});
watch(issueOpen, (open) => {
    if (!open) resetIssue();
});
watch(adjustOpen, (open) => {
    if (!open) resetAdjust();
});

defineOptions({
    layout: { breadcrumbs: [{ title: 'Inventory', href: '/inventory' }] },
});

const money = (value: number) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
const qty = (value: number) =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);

function defaultUnitId(
    product: InventoryProductOption,
    mode: 'in' | 'out',
): string {
    const preferred =
        mode === 'in'
            ? product.units.find((unit) => unit.is_default_purchase_unit)
            : product.units.find((unit) => unit.is_base_unit);
    return String((preferred ?? product.units[0])?.id ?? '');
}
function unitById(product: InventoryProductOption | null, unitId: string) {
    return product?.units.find((unit) => String(unit.id) === unitId) ?? null;
}
function unitOptions(product: InventoryProductOption | null) {
    if (!product) return [];
    return product.units.map((unit) => ({
        value: String(unit.id),
        label: unit.is_base_unit
            ? `${unit.name} (satuan dasar)`
            : `${unit.name} · ${qty(unit.conversion_quantity)} ${product.unit}`,
    }));
}
function convertedQuantity(
    quantity: number | null | undefined,
    conversion: number | undefined,
): number {
    if (!quantity || !conversion) return 0;
    return quantity * conversion;
}
function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}
function applyFilters(): void {
    router.get(
        '/inventory',
        {
            search: filters.search || undefined,
            stock: filters.stock === 'all' ? undefined : filters.stock,
        },
        { preserveState: true, replace: true },
    );
}
function resetFilters(): void {
    filters.search = '';
    filters.stock = 'all';
    applyFilters();
}
function filterLowStock(): void {
    filters.stock = 'low';
    applyFilters();
}
function resetReceive(): void {
    receiveProduct.value = null;
    receiveUnitId.value = '';
    receiveForm.reset();
    receiveForm.clearErrors();
}
function resetIssue(): void {
    issueProduct.value = null;
    issueUnitId.value = '';
    issueForm.reset();
    issueForm.clearErrors();
}
function resetAdjust(): void {
    adjustProduct.value = null;
    adjustForm.reset();
    adjustForm.clearErrors();
}
function openReceive(product?: InventoryProductOption): void {
    resetReceive();
    receiveProduct.value = product ?? null;
    receiveOpen.value = true;
}
function openIssue(product?: InventoryProductOption): void {
    resetIssue();
    issueProduct.value = product ?? null;
    issueOpen.value = true;
}
function openAdjust(product?: InventoryProductOption): void {
    resetAdjust();
    adjustProduct.value = product ?? null;
    if (product) {
        adjustForm.counted_quantity = product.stock;
    }
    adjustOpen.value = true;
}
function submitReceive(): void {
    receiveForm.product_unit_id = Number(receiveUnitId.value);
    receiveForm.post('/inventory/receipts', {
        preserveScroll: true,
        onSuccess: () => {
            receiveOpen.value = false;
        },
    });
}
function submitIssue(): void {
    issueForm.product_unit_id = Number(issueUnitId.value);
    issueForm.post('/inventory/issues', {
        preserveScroll: true,
        onSuccess: () => {
            issueOpen.value = false;
        },
    });
}
function submitAdjust(): void {
    adjustForm.product_id = adjustProduct.value?.id ?? 0;
    adjustForm.post('/inventory/adjustments', {
        preserveScroll: true,
        onSuccess: () => {
            adjustOpen.value = false;
        },
    });
}
function typeClass(type: string): string {
    if (
        type === 'stock_receipt' ||
        type === 'purchase_receipt' ||
        type === 'sale_return' ||
        type === 'opening_balance'
    ) {
        return 'bg-emerald-50 text-emerald-800';
    }
    if (type === 'stock_issue' || type === 'sale') {
        return 'bg-red-50 text-red-700';
    }
    if (type === 'stock_count') {
        return 'bg-amber-50 text-amber-800';
    }
    return 'bg-muted text-muted-foreground';
}
function signedQty(value: number): string {
    const formatted = qty(Math.abs(value));
    if (value > 0) return `+${formatted}`;
    if (value < 0) return `-${formatted}`;
    return formatted;
}
</script>

<template>
    <Head title="Inventory" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Inventory</h1>
                <p class="text-muted-foreground mt-2">
                    Cari produk, catat stok masuk/keluar, lalu pilih satuannya.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button type="button" @click="openReceive()">
                    <PackagePlus class="size-4" />Stok masuk
                </Button>
                <Button type="button" variant="outline" @click="openIssue()">
                    <PackageMinus class="size-4" />Stok keluar
                </Button>
                <Button type="button" variant="outline" @click="openAdjust()">
                    <ClipboardCheck class="size-4" />Stok opname
                </Button>
            </div>
        </header>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="app-card p-5">
                <Boxes class="text-primary size-5" />
                <p class="text-muted-foreground mt-3 text-sm">Produk</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ stats.product_count }}
                </p>
            </div>
            <div class="app-card p-5">
                <TrendingUp class="text-primary size-5" />
                <p class="text-muted-foreground mt-3 text-sm">Nilai stok</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ money(stats.total_value) }}
                </p>
            </div>
            <button
                type="button"
                class="app-card hover:border-primary/40 p-5 text-left transition"
                @click="filterLowStock"
            >
                <AlertTriangle class="size-5 text-amber-600" />
                <p class="text-muted-foreground mt-3 text-sm">Stok menipis</p>
                <p class="mt-1 text-2xl font-semibold">
                    {{ stats.low_stock_count }}
                </p>
            </button>
        </div>

        <section class="app-card p-5">
            <form
                class="grid gap-4 md:grid-cols-[minmax(220px,1fr)_220px_auto] md:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="inventory-search">Cari</Label>
                    <div class="relative">
                        <Search
                            class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                        />
                        <Input
                            id="inventory-search"
                            v-model="filters.search"
                            class="pl-10"
                            placeholder="Nama, SKU, atau barcode"
                        />
                    </div>
                </div>
                <div class="app-form-field">
                    <Label for="stock-filter">Status stok</Label>
                    <CustomSelect
                        id="stock-filter"
                        v-model="filters.stock"
                        :options="stockOptions"
                    />
                </div>
                <div class="flex gap-2">
                    <Button type="submit">Cari</Button>
                    <Button
                        type="button"
                        variant="outline"
                        @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Saldo stok</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    {{ balances.total }} produk
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[880px] text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Produk</th>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-right">Stok</th>
                            <th class="px-5 py-3 text-right">MAV/unit</th>
                            <th class="px-5 py-3 text-right">Nilai stok</th>
                            <th class="w-40 px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in balances.data"
                            :key="row.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <p class="font-semibold">{{ row.product }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ row.sku }}
                                </p>
                            </td>
                            <td class="px-5 py-4">{{ row.location }}</td>
                            <td class="px-5 py-4 text-right">
                                <p
                                    class="font-semibold"
                                    :class="
                                        row.is_low_stock ? 'text-amber-600' : ''
                                    "
                                >
                                    {{ qty(row.quantity) }} {{ row.unit }}
                                </p>
                                <p
                                    v-if="row.is_low_stock"
                                    class="text-xs text-amber-700"
                                >
                                    Min. {{ qty(row.minimum_stock) }}
                                    {{ row.unit }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right">
                                {{ money(row.average_cost) }}
                            </td>
                            <td class="px-5 py-4 text-right font-semibold">
                                {{ money(row.stock_value) }}
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Stok masuk ${row.product}`"
                                        @click="openReceive(row.product_option)"
                                    >
                                        <PackagePlus class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Stok keluar ${row.product}`"
                                        @click="openIssue(row.product_option)"
                                    >
                                        <PackageMinus class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Stok opname ${row.product}`"
                                        @click="openAdjust(row.product_option)"
                                    >
                                        <ClipboardCheck class="size-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!balances.data.length">
                            <td
                                colspan="6"
                                class="text-muted-foreground px-5 py-16 text-center"
                            >
                                <Boxes class="mx-auto mb-3 size-8" />
                                {{
                                    filters.search || filters.stock !== 'all'
                                        ? 'Produk tidak ditemukan'
                                        : 'Belum ada saldo stok'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="balances.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ balances.from }}–{{ balances.to }} dari
                    {{ balances.total }}
                </p>
                <div class="flex gap-1">
                    <Button
                        v-for="link in balances.links"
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

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Riwayat pergerakan</h2>
            </div>
            <div v-if="transactions.length" class="divide-y">
                <div
                    v-for="transaction in transactions"
                    :key="transaction.id"
                    class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 text-sm"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                :class="typeClass(transaction.type)"
                                >{{ transaction.type_label }}</span
                            >
                            <p class="font-semibold">
                                {{
                                    transaction.lines[0]?.product ||
                                    transaction.number
                                }}
                            </p>
                        </div>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ transaction.number }} ·
                            {{ transaction.occurred_at }}
                            <template v-if="transaction.notes">
                                · {{ transaction.notes }}
                            </template>
                        </p>
                    </div>
                    <div class="text-right">
                        <p
                            v-for="(line, index) in transaction.lines"
                            :key="`${transaction.id}-${index}`"
                            :class="
                                line.base_quantity >= 0
                                    ? 'text-emerald-700'
                                    : 'text-red-600'
                            "
                            class="font-semibold"
                        >
                            {{ signedQty(line.quantity) }} {{ line.unit }}
                        </p>
                        <p class="text-muted-foreground text-xs">
                            MAV
                            {{
                                money(
                                    transaction.lines[0]?.average_cost_after ||
                                        0,
                                )
                            }}
                        </p>
                    </div>
                </div>
            </div>
            <div
                v-else
                class="text-muted-foreground px-5 py-12 text-center text-sm"
            >
                Belum ada pergerakan stok.
            </div>
        </section>

        <Dialog v-model:open="receiveOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Stok masuk</DialogTitle>
                    <DialogDescription>
                        Pilih produk dulu, lalu satuannya. Harga modal
                        memperbarui MAV otomatis.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitReceive">
                    <div class="app-form-field">
                        <Label for="receive-product" required>Produk</Label>
                        <ProductSearchCombobox
                            id="receive-product"
                            v-model="receiveProduct"
                            :disabled="receiveForm.processing"
                            :autofocus="!receiveProduct"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="receive-unit" required>Satuan</Label>
                        <CustomSelect
                            id="receive-unit"
                            v-model="receiveUnitId"
                            :options="unitOptions(receiveProduct)"
                            :disabled="!receiveProduct"
                            placeholder="Pilih satuan"
                            :search-threshold="5"
                        />
                        <p
                            v-if="receiveUnit && !receiveUnit.is_base_unit"
                            class="text-muted-foreground text-xs"
                        >
                            1 {{ receiveUnit.name }} =
                            {{ qty(receiveUnit.conversion_quantity) }}
                            {{ receiveProduct?.unit }}
                        </p>
                        <InputError
                            :message="receiveForm.errors.product_unit_id"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="app-form-field">
                            <Label for="receive-quantity" required
                                >Jumlah diterima</Label
                            >
                            <Input
                                id="receive-quantity"
                                v-model="receiveForm.quantity"
                                type="number"
                                min="0.0001"
                                step="0.0001"
                            />
                            <p
                                v-if="
                                    receiveBaseQuantity &&
                                    receiveUnit &&
                                    !receiveUnit.is_base_unit
                                "
                                class="text-muted-foreground text-xs"
                            >
                                Setara {{ qty(receiveBaseQuantity) }}
                                {{ receiveProduct?.unit }}
                            </p>
                            <InputError
                                :message="receiveForm.errors.quantity"
                            />
                        </div>
                        <div class="app-form-field">
                            <Label for="receive-cost" required>
                                Harga modal per
                                {{ receiveUnit?.name || 'satuan' }}
                            </Label>
                            <CurrencyInput
                                id="receive-cost"
                                v-model="receiveForm.unit_cost"
                            />
                            <InputError
                                :message="receiveForm.errors.unit_cost"
                            />
                        </div>
                    </div>
                    <div class="app-form-field">
                        <Label for="receive-notes">Catatan</Label>
                        <Input
                            id="receive-notes"
                            v-model="receiveForm.notes"
                            placeholder="Nomor faktur atau pemasok"
                        />
                        <InputError :message="receiveForm.errors.notes" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="receiveOpen = false"
                            >Batal</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                receiveForm.processing ||
                                !receiveProduct ||
                                !receiveUnitId
                            "
                        >
                            <PackagePlus class="size-4" />
                            {{
                                receiveForm.processing
                                    ? 'Menyimpan…'
                                    : 'Simpan stok masuk'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="issueOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Stok keluar</DialogTitle>
                    <DialogDescription>
                        Untuk rusak, kadaluarsa, atau pemakaian internal. Stok
                        tidak boleh minus.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitIssue">
                    <div class="app-form-field">
                        <Label for="issue-product" required>Produk</Label>
                        <ProductSearchCombobox
                            id="issue-product"
                            v-model="issueProduct"
                            :disabled="issueForm.processing"
                            :autofocus="!issueProduct"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="issue-unit" required>Satuan</Label>
                        <CustomSelect
                            id="issue-unit"
                            v-model="issueUnitId"
                            :options="unitOptions(issueProduct)"
                            :disabled="!issueProduct"
                            placeholder="Pilih satuan"
                            :search-threshold="5"
                        />
                        <p
                            v-if="issueProduct && issueUnit"
                            class="text-muted-foreground text-xs"
                        >
                            Tersedia {{ qty(issueAvailable) }}
                            {{ issueUnit.name }} dari
                            {{ qty(issueProduct.stock) }}
                            {{ issueProduct.unit }}
                        </p>
                        <InputError
                            :message="issueForm.errors.product_unit_id"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="issue-quantity" required
                            >Jumlah keluar</Label
                        >
                        <Input
                            id="issue-quantity"
                            v-model="issueForm.quantity"
                            type="number"
                            min="0.0001"
                            step="0.0001"
                        />
                        <p
                            v-if="
                                issueBaseQuantity &&
                                issueUnit &&
                                !issueUnit.is_base_unit
                            "
                            class="text-muted-foreground text-xs"
                        >
                            Setara {{ qty(issueBaseQuantity) }}
                            {{ issueProduct?.unit }}
                        </p>
                        <InputError :message="issueForm.errors.quantity" />
                    </div>
                    <div class="app-form-field">
                        <Label for="issue-notes" required>Alasan</Label>
                        <Textarea
                            id="issue-notes"
                            v-model="issueForm.notes"
                            placeholder="Contoh: kemasan rusak saat kirim, kadaluarsa, atau pemakaian toko"
                        />
                        <InputError :message="issueForm.errors.notes" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="issueOpen = false"
                            >Batal</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                issueForm.processing ||
                                !issueProduct ||
                                !issueUnitId
                            "
                        >
                            <PackageMinus class="size-4" />
                            {{
                                issueForm.processing
                                    ? 'Menyimpan…'
                                    : 'Simpan stok keluar'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="adjustOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Stok opname</DialogTitle>
                    <DialogDescription>
                        Masukkan jumlah fisik dalam satuan dasar. Selisih
                        dicatat permanen di ledger.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitAdjust">
                    <div class="app-form-field">
                        <Label for="adjust-product" required>Produk</Label>
                        <ProductSearchCombobox
                            id="adjust-product"
                            v-model="adjustProduct"
                            :disabled="adjustForm.processing"
                            :autofocus="!adjustProduct"
                        />
                        <p
                            v-if="adjustProduct"
                            class="text-muted-foreground text-xs"
                        >
                            Stok sistem {{ qty(adjustProduct.stock) }}
                            {{ adjustProduct.unit }}
                        </p>
                        <InputError :message="adjustForm.errors.product_id" />
                    </div>
                    <div class="app-form-field">
                        <Label for="counted-quantity" required
                            >Jumlah terhitung</Label
                        >
                        <Input
                            id="counted-quantity"
                            v-model="adjustForm.counted_quantity"
                            type="number"
                            min="0"
                            step="0.0001"
                        />
                        <InputError
                            :message="adjustForm.errors.counted_quantity"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="adjustment-reason" required
                            >Alasan selisih</Label
                        >
                        <Input
                            id="adjustment-reason"
                            v-model="adjustForm.reason"
                            placeholder="Contoh: hasil stok opname bulanan"
                        />
                        <InputError :message="adjustForm.errors.reason" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="adjustOpen = false"
                            >Batal</Button
                        >
                        <Button
                            type="submit"
                            :disabled="adjustForm.processing || !adjustProduct"
                        >
                            <ClipboardCheck class="size-4" />Simpan penyesuaian
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
