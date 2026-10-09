<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { PackagePlus, Plus, Search, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import ProductSearchCombobox from '@/components/products/ProductSearchCombobox.vue';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { confirmDialog } from '@/composables/useConfirmDialog';
import type { InventoryProductOption } from '@/services/api/inventory';

type UnitOption = {
    id: number;
    name: string;
    abbreviation: string;
    conversion_quantity: number;
    is_base_unit: boolean;
    is_default_purchase_unit: boolean;
    is_default_sale_unit: boolean;
};

type LineItem = {
    key: string;
    product_id: number;
    product_name: string;
    sku: string;
    base_unit: string;
    unit_id: number;
    quantity: number;
    unit_cost: number | null;
    notes: string;
    units: UnitOption[];
};

type ReceivingDetail = {
    id: number;
    number: string;
    received_at: string;
    reason: string;
    supplier_name: string | null;
    notes: string | null;
    items: Array<{
        product_id: number;
        product_name: string;
        sku: string | null;
        base_unit: string;
        unit_id: number;
        quantity: number;
        unit_cost: number | null;
        notes: string | null;
        units: UnitOption[];
    }>;
};

const props = defineProps<{
    receiving: ReceivingDetail | null;
    reasonOptions: Array<{ value: string; label: string }>;
    defaultLocation: { name: string };
    defaults: { received_at: string } | null;
    can: { complete: boolean };
}>();

const productSearch = useTemplateRef<{
    focus: () => Promise<void>;
    clear: () => void;
}>('productSearch');
const selectedProduct = ref<InventoryProductOption | null>(null);
const lineFilter = ref('');
let lineSeq = 0;

function nextKey(): string {
    lineSeq += 1;
    return `line-${lineSeq}`;
}

function defaultUnit(units: UnitOption[]): UnitOption | undefined {
    return (
        units.find((unit) => unit.is_default_purchase_unit) ??
        units.find((unit) => unit.is_base_unit) ??
        units[0]
    );
}

const initialItems: LineItem[] = (props.receiving?.items ?? []).map((item) => ({
    key: nextKey(),
    product_id: item.product_id,
    product_name: item.product_name,
    sku: item.sku ?? '',
    base_unit: item.base_unit,
    unit_id: item.unit_id,
    quantity: item.quantity,
    unit_cost: item.unit_cost,
    notes: item.notes ?? '',
    units: item.units,
}));

const form = useForm({
    received_at:
        props.receiving?.received_at ?? props.defaults?.received_at ?? '',
    reason: props.receiving?.reason ?? 'supplier_purchase',
    supplier_name: props.receiving?.supplier_name ?? '',
    notes: props.receiving?.notes ?? '',
    items: initialItems,
    complete: false as boolean,
});

const filteredItems = computed(() => {
    const query = lineFilter.value.trim().toLowerCase();
    if (!query) return form.items;
    return form.items.filter(
        (item) =>
            item.product_name.toLowerCase().includes(query) ||
            item.sku.toLowerCase().includes(query),
    );
});

const lineCount = computed(() => form.items.length);
const totalBaseQty = computed(() =>
    form.items.reduce((sum, item) => {
        const unit = item.units.find((u) => u.id === item.unit_id);
        const conversion = unit?.conversion_quantity ?? 1;
        return sum + item.quantity * conversion;
    }, 0),
);

const formatNumber = (value: number): string =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);

watch(selectedProduct, async (product) => {
    if (!product) return;
    addProduct(product);
    selectedProduct.value = null;
    await nextTick();
    productSearch.value?.clear();
    await productSearch.value?.focus();
});

function defaultUnitCost(baseCost: number, conversion: number): number | null {
    if (!(baseCost > 0)) return null;
    const factor = conversion > 0 ? conversion : 1;

    return Math.round(baseCost * factor * 10000) / 10000;
}

function addProduct(product: InventoryProductOption): void {
    const unit = defaultUnit(product.units);
    if (!unit) return;

    const existingIndex = form.items.findIndex(
        (item) => item.product_id === product.id && item.unit_id === unit.id,
    );
    if (existingIndex >= 0) {
        form.items[existingIndex].quantity = Number(
            (Number(form.items[existingIndex].quantity) + 1).toFixed(4),
        );
        void focusQty(existingIndex);
        return;
    }

    form.items.push({
        key: nextKey(),
        product_id: product.id,
        product_name: product.name,
        sku: product.sku,
        base_unit: product.unit,
        unit_id: unit.id,
        quantity: 1,
        unit_cost: defaultUnitCost(
            product.cost_price,
            unit.conversion_quantity,
        ),
        notes: '',
        units: product.units,
    });
    void focusQty(form.items.length - 1);
}

async function focusQty(index: number): Promise<void> {
    await nextTick();
    const el = document.querySelector<HTMLInputElement>(
        `[data-qty-index="${index}"]`,
    );
    if (el) {
        el.focus();
        el.select();
    }
}

function unitOptions(item: LineItem) {
    return item.units.map((unit) => ({
        value: String(unit.id),
        label: `${unit.name} (${unit.abbreviation})`,
    }));
}

function unitModel(item: LineItem): string {
    return String(item.unit_id);
}

function setUnit(item: LineItem, value: string): void {
    const unitId = Number(value);
    const clash = form.items.some(
        (other) =>
            other.key !== item.key &&
            other.product_id === item.product_id &&
            other.unit_id === unitId,
    );
    if (clash) {
        return;
    }
    const previous = item.units.find((unit) => unit.id === item.unit_id);
    const next = item.units.find((unit) => unit.id === unitId);
    const previousConversion = previous?.conversion_quantity || 1;
    const nextConversion = next?.conversion_quantity || 1;
    if (item.unit_cost != null && previousConversion > 0) {
        item.unit_cost =
            Math.round(
                (item.unit_cost / previousConversion) * nextConversion * 10000,
            ) / 10000;
    }
    item.unit_id = unitId;
}

function basePreview(item: LineItem): string {
    const unit = item.units.find((u) => u.id === item.unit_id);
    const conversion = unit?.conversion_quantity ?? 1;
    const base = Number((item.quantity * conversion).toFixed(4));
    return `${formatNumber(base)} ${item.base_unit}`;
}

function removeItem(key: string): void {
    form.items = form.items.filter((item) => item.key !== key);
}

function payloadItems() {
    return form.items.map((item) => ({
        product_id: item.product_id,
        unit_id: item.unit_id,
        quantity: item.quantity,
        unit_cost: item.unit_cost,
        notes: item.notes || null,
    }));
}

function saveDraft(): void {
    form.complete = false;
    submit();
}

async function completeReceiving(): Promise<void> {
    if (!props.can.complete) return;
    if (form.items.length === 0) return;

    const confirmed = await confirmDialog({
        title: 'Terima stok sekarang?',
        description: `${lineCount.value} produk akan menambah stok. Penerimaan yang sudah selesai tidak bisa diubah.`,
        confirmLabel: 'Terima Stok',
        cancelLabel: 'Batal',
    });
    if (!confirmed) return;

    form.complete = true;
    submit();
}

function submit(): void {
    const data = {
        received_at: form.received_at,
        reason: form.reason,
        supplier_name: form.supplier_name || null,
        notes: form.notes || null,
        items: payloadItems(),
        complete: form.complete,
    };

    if (props.receiving) {
        form.transform(() => data).put(
            `/stock-receivings/${props.receiving.id}`,
            {
                preserveScroll: true,
            },
        );
        return;
    }

    form.transform(() => data).post('/stock-receivings', {
        preserveScroll: true,
    });
}

async function deleteDraft(): Promise<void> {
    if (!props.receiving) return;
    const confirmed = await confirmDialog({
        title: 'Hapus draft penerimaan?',
        description: 'Draft akan dihapus dan tidak menambah stok.',
        confirmLabel: 'Hapus draft',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;
    router.delete(`/stock-receivings/${props.receiving.id}`);
}

const title = props.receiving
    ? `Edit ${props.receiving.number}`
    : 'Buat Penerimaan';

defineOptions({
    layout: (pageProps: { receiving: ReceivingDetail | null }) => ({
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Penerimaan Stok', href: '/stock-receivings' },
            ...(pageProps.receiving
                ? [
                      {
                          title: pageProps.receiving.number,
                          href: `/stock-receivings/${pageProps.receiving.id}`,
                      },
                      { title: 'Edit' },
                  ]
                : [{ title: 'Buat Penerimaan' }]),
        ],
    }),
});
</script>

<template>
    <Head :title="title" />
    <main class="app-page pb-28">
        <header class="app-page-header">
            <div>
                <h1 class="app-page-title">{{ title }}</h1>
                <p class="text-muted-foreground">
                    Tambah banyak produk dengan cepat lewat pencarian, lalu
                    sesuaikan jumlah di tabel.
                </p>
            </div>
        </header>

        <section class="app-card">
            <div class="app-card-header">
                <h2 class="font-semibold">Informasi penerimaan</h2>
            </div>
            <div class="app-card-body app-form-stack">
                <div class="grid gap-4 md:grid-cols-3">
                    <div class="app-form-field">
                        <Label required>Tanggal Penerimaan</Label>
                        <DatePicker v-model="form.received_at" />
                        <InputError :message="form.errors.received_at" />
                    </div>
                    <div class="app-form-field">
                        <Label required>Alasan Penerimaan</Label>
                        <CustomSelect
                            v-model="form.reason"
                            :options="reasonOptions"
                        />
                        <InputError :message="form.errors.reason" />
                    </div>
                    <div class="app-form-field">
                        <Label>Cabang Tujuan</Label>
                        <Input :model-value="defaultLocation.name" disabled />
                    </div>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="app-form-field">
                        <Label for="supplier-name">Nama Supplier</Label>
                        <Input
                            id="supplier-name"
                            v-model="form.supplier_name"
                            placeholder="Opsional"
                        />
                        <InputError :message="form.errors.supplier_name" />
                    </div>
                    <div class="app-form-field">
                        <Label>Catatan</Label>
                        <Textarea
                            v-model="form.notes"
                            rows="2"
                            placeholder="Opsional: nomor faktur atau keterangan lain"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </div>
            </div>
        </section>

        <section class="app-card overflow-hidden">
            <div
                class="app-card-header flex flex-wrap items-center justify-between gap-3 border-b"
            >
                <div>
                    <h2 class="font-semibold">Produk diterima</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ lineCount }} baris · total
                        {{ formatNumber(totalBaseQty) }} satuan dasar
                    </p>
                </div>
                <PackagePlus class="text-primary size-5" />
            </div>

            <div class="space-y-4 border-b bg-emerald-50/40 p-4 sm:p-5">
                <div class="app-form-field">
                    <Label for="receiving-product-search">Tambah Produk</Label>
                    <ProductSearchCombobox
                        id="receiving-product-search"
                        ref="productSearch"
                        v-model="selectedProduct"
                        search-url="/stock-receivings/products"
                        placeholder="Ketik nama, SKU, atau scan barcode — Enter untuk pilih"
                        autofocus
                    />
                    <p class="text-muted-foreground mt-2 text-xs">
                        Produk langsung masuk daftar. Baris yang sama digabung
                        (+1). Tekan Enter pada jumlah untuk kembali ke
                        pencarian.
                    </p>
                </div>
            </div>

            <div
                v-if="form.items.length > 8"
                class="border-b px-4 py-3 sm:px-5"
            >
                <div class="relative max-w-sm">
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        v-model="lineFilter"
                        class="pl-10"
                        placeholder="Saring baris di daftar…"
                    />
                </div>
            </div>

            <InputError class="px-5 pt-3" :message="form.errors.items" />

            <div class="max-h-[min(28rem,55vh)] overflow-auto">
                <table class="w-full min-w-[920px] text-sm">
                    <thead
                        class="bg-muted/50 text-muted-foreground sticky top-0 z-10"
                    >
                        <tr>
                            <th class="px-4 py-3 text-left">Produk</th>
                            <th class="w-44 px-4 py-3 text-left">Satuan</th>
                            <th class="w-36 px-4 py-3 text-right">
                                Jumlah Diterima
                            </th>
                            <th class="w-40 px-4 py-3 text-right">
                                Harga modal
                            </th>
                            <th class="w-36 px-4 py-3 text-right">
                                ≈ Satuan dasar
                            </th>
                            <th class="w-14 px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in filteredItems"
                            :key="item.key"
                            class="border-t"
                        >
                            <td class="px-4 py-3 align-top">
                                <p class="font-semibold">
                                    {{ item.product_name }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ item.sku }}
                                </p>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <CustomSelect
                                    :model-value="unitModel(item)"
                                    :options="unitOptions(item)"
                                    @update:model-value="
                                        (value) => setUnit(item, String(value))
                                    "
                                />
                            </td>
                            <td class="px-4 py-3 align-top">
                                <Input
                                    :data-qty-index="
                                        form.items.findIndex(
                                            (row) => row.key === item.key,
                                        )
                                    "
                                    v-model.number="item.quantity"
                                    type="number"
                                    min="0.0001"
                                    step="any"
                                    class="text-right"
                                    @keydown.enter.prevent="
                                        productSearch?.focus()
                                    "
                                />
                                <InputError
                                    :message="
                                        form.errors[
                                            `items.${form.items.findIndex((row) => row.key === item.key)}.quantity`
                                        ]
                                    "
                                />
                            </td>
                            <td class="px-4 py-3 align-top">
                                <CurrencyInput
                                    v-model="item.unit_cost"
                                    placeholder="Opsional"
                                />
                            </td>
                            <td
                                class="text-muted-foreground px-4 py-3 text-right align-top tabular-nums"
                            >
                                {{ basePreview(item) }}
                            </td>
                            <td class="px-4 py-3 align-top">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="border-destructive/40 text-destructive hover:bg-destructive/5"
                                    :aria-label="`Hapus ${item.product_name}`"
                                    @click="removeItem(item.key)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!form.items.length">
                            <td colspan="6" class="px-5 py-14 text-center">
                                <Plus
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Belum ada produk
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Gunakan pencarian di atas untuk menambah
                                    baris penerimaan.
                                </p>
                            </td>
                        </tr>
                        <tr
                            v-else-if="
                                form.items.length && !filteredItems.length
                            "
                        >
                            <td
                                colspan="6"
                                class="text-muted-foreground px-5 py-10 text-center"
                            >
                                Tidak ada baris yang cocok dengan saringan.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div
            class="border-border bg-background/95 fixed inset-x-0 bottom-0 z-40 border-t shadow-[0_-8px_24px_rgba(15,23,42,0.06)] backdrop-blur"
        >
            <div
                class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8"
            >
                <div class="text-sm">
                    <p class="font-semibold">
                        {{ lineCount }} produk siap diterima
                    </p>
                    <p class="text-muted-foreground">
                        Total ≈ {{ formatNumber(totalBaseQty) }} satuan dasar
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="receiving"
                        type="button"
                        variant="outline"
                        class="border-destructive/40 text-destructive"
                        :disabled="form.processing"
                        @click="deleteDraft"
                    >
                        Hapus draft
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing || lineCount === 0"
                        @click="saveDraft"
                    >
                        Simpan Draft
                    </Button>
                    <Button
                        v-if="can.complete"
                        type="button"
                        :disabled="form.processing || lineCount === 0"
                        @click="completeReceiving"
                    >
                        Terima Stok
                    </Button>
                </div>
            </div>
        </div>
    </main>
</template>
