<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, PackageOpen, Save, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import ProductSearchCombobox from '@/components/products/ProductSearchCombobox.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    inventoryProductsAt,
    type InventoryProductOption,
    type InventoryProductUnit,
} from '@/services/api/inventory';

type Option = { value: string; label: string };

const props = defineProps<{
    reasonOptions: Option[];
    locations: Option[];
    defaults: { adjusted_at: string; location_id: string };
}>();

type Line = {
    key: string;
    product: InventoryProductOption;
    product_id: number;
    product_unit_id: string;
    new_quantity: string;
};

const productSearch = useTemplateRef<{
    focus: () => Promise<void>;
    clear: () => void;
}>('productSearch');
const selected = ref<InventoryProductOption | null>(null);
const form = useForm<{
    adjusted_at: string;
    location_id: string;
    reason: string;
    notes: string;
    items: Line[];
}>({
    adjusted_at: props.defaults.adjusted_at,
    location_id: props.defaults.location_id,
    reason: props.reasonOptions[0]?.value ?? '',
    notes: '',
    items: [],
});
const searchParams = computed(() => ({
    location_id: Number(form.location_id) || undefined,
}));

watch(selected, async (product) => {
    if (!product) return;
    const unit =
        product.units.find((item) => item.is_base_unit) ?? product.units[0];
    if (unit && !form.items.some((item) => item.product_id === product.id)) {
        form.items.push({
            key: `product-${product.id}`,
            product,
            product_id: product.id,
            product_unit_id: String(unit.id),
            new_quantity: '',
        });
    }
    selected.value = null;
    await nextTick();
    productSearch.value?.clear();
});

const refreshingStock = ref(false);
const stockError = ref('');
let stockRequest = 0;

watch(
    () => form.location_id,
    async (locationId) => {
        stockError.value = '';
        if (!locationId || !form.items.length) return;
        const request = ++stockRequest;
        refreshingStock.value = true;
        try {
            const products = await inventoryProductsAt(
                Number(locationId),
                form.items.map((line) => line.product_id),
            );
            if (request !== stockRequest) return;
            const byId = new Map(products.map((product) => [product.id, product]));
            form.items.forEach((line) => {
                line.product = byId.get(line.product_id) ?? line.product;
            });
        } catch {
            if (request === stockRequest) {
                stockError.value =
                    'Stok lokasi ini gagal dimuat. Pilih ulang lokasi untuk mencoba lagi.';
            }
        } finally {
            if (request === stockRequest) refreshingStock.value = false;
        }
    },
);

function selectedUnit(line: Line): InventoryProductUnit | undefined {
    return line.product.units.find(
        (unit) => unit.id === Number(line.product_unit_id),
    );
}

function unitOptions(line: Line): Option[] {
    return line.product.units.map((unit) => ({
        value: String(unit.id),
        label: `${unit.name} (${unit.abbreviation})`,
    }));
}

function setUnit(line: Line, value: string): void {
    const previous = selectedUnit(line);
    const next = line.product.units.find((unit) => unit.id === Number(value));
    if (!next) return;

    if (line.new_quantity !== '' && previous) {
        const baseTarget =
            Number(line.new_quantity) * previous.conversion_quantity;
        line.new_quantity = String(
            Number((baseTarget / next.conversion_quantity).toFixed(4)),
        );
    }
    line.product_unit_id = value;
}

function currentQuantity(line: Line): number {
    const conversion = selectedUnit(line)?.conversion_quantity ?? 1;
    return Number((line.product.stock / conversion).toFixed(4));
}

function targetQuantity(line: Line): number | null {
    if (line.new_quantity === '') return null;
    const value = Number(line.new_quantity);
    return Number.isFinite(value) && value >= 0 ? value : null;
}

function baseDifference(line: Line): number | null {
    const target = targetQuantity(line);
    if (target === null) return null;
    const conversion = selectedUnit(line)?.conversion_quantity ?? 1;
    return Number((target * conversion - line.product.stock).toFixed(4));
}

function unitDifference(line: Line): number | null {
    const target = targetQuantity(line);
    return target === null
        ? null
        : Number((target - currentQuantity(line)).toFixed(4));
}

function lineValue(line: Line): number | null {
    const difference = baseDifference(line);
    return difference === null ? null : difference * line.product.average_cost;
}

const completedLines = computed(() =>
    form.items.filter((line) => targetQuantity(line) !== null),
);
const increasedLines = computed(
    () =>
        completedLines.value.filter((line) => (baseDifference(line) ?? 0) > 0)
            .length,
);
const decreasedLines = computed(
    () =>
        completedLines.value.filter((line) => (baseDifference(line) ?? 0) < 0)
            .length,
);
const netValue = computed(() =>
    completedLines.value.reduce(
        (total, line) => total + (lineValue(line) ?? 0),
        0,
    ),
);
const canSubmit = computed(
    () =>
        !refreshingStock.value &&
        form.items.length > 0 &&
        completedLines.value.length === form.items.length &&
        increasedLines.value + decreasedLines.value > 0,
);

const formatQuantity = (value: number): string =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);
const signedQuantity = (value: number): string =>
    `${value > 0 ? '+' : ''}${formatQuantity(value)}`;
const signedCurrency = (value: number): string => {
    const amount = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Math.abs(value));
    return value > 0 ? `+${amount}` : value < 0 ? `−${amount}` : amount;
};
const changeClass = (value: number | null): string =>
    (value ?? 0) > 0
        ? 'text-emerald-700'
        : (value ?? 0) < 0
          ? 'text-red-700'
          : 'text-muted-foreground';

function itemError(index: number, field: string): string | undefined {
    return form.errors[`items.${index}.${field}` as keyof typeof form.errors];
}

function removeLine(index: number): void {
    form.items.splice(index, 1);
}

function submit(): void {
    form.transform((data) => ({
        adjusted_at: data.adjusted_at,
        location_id: Number(data.location_id),
        reason: data.reason,
        notes: data.notes || null,
        items: data.items.map((item) => ({
            product_id: item.product_id,
            product_unit_id: Number(item.product_unit_id),
            new_quantity: Number(item.new_quantity),
        })),
    })).post('/inventory/adjustments', { preserveScroll: true });
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Stock Adjustment', href: '/inventory/adjustments' },
            { title: 'Buat Penyesuaian' },
        ],
    },
});
</script>

<template>
    <Head title="Buat Stock Adjustment" />
    <main class="app-page">
        <header class="app-page-header">
            <div>
                <h1 class="app-page-title">Buat Stock Adjustment</h1>
                <p class="text-muted-foreground mt-1">
                    Masukkan jumlah stok yang benar berdasarkan hasil
                    pemeriksaan fisik.
                </p>
            </div>
        </header>

        <form class="flex min-w-0 flex-col gap-6" @submit.prevent="submit">
            <section class="app-card divide-y">
                <div class="app-card-body">
                    <h2 class="font-semibold">Informasi Penyesuaian</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Stok langsung berubah saat disimpan. Tanggal dicatat
                        sebagai tanggal dokumen.
                    </p>
                </div>
                <div class="app-card-body grid gap-5 md:grid-cols-3">
                    <div class="app-form-field">
                        <Label required>Tanggal Penyesuaian</Label>
                        <DatePicker
                            v-model="form.adjusted_at"
                            :max-date="defaults.adjusted_at"
                        />
                        <InputError :message="form.errors.adjusted_at" />
                    </div>
                    <div class="app-form-field">
                        <Label for="location" required>Lokasi</Label>
                        <CustomSelect
                            id="location"
                            v-model="form.location_id"
                            :options="locations"
                            :disabled="locations.length <= 1"
                        />
                        <InputError
                            :message="form.errors.location_id || stockError"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="reason" required>Alasan</Label>
                        <CustomSelect
                            id="reason"
                            v-model="form.reason"
                            :options="reasonOptions"
                        />
                        <InputError :message="form.errors.reason" />
                    </div>
                    <div class="app-form-field md:col-span-3">
                        <Label for="adjustment-notes">Catatan</Label>
                        <Textarea
                            id="adjustment-notes"
                            v-model="form.notes"
                            rows="2"
                            placeholder="Opsional: contoh hasil hitung rak penyimpanan"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </div>
            </section>

            <section class="app-card min-w-0 divide-y">
                <div class="app-card-body flex flex-col gap-5">
                    <div>
                        <h2 class="font-semibold">Produk yang Disesuaikan</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Cari produk, lalu isi stok seharusnya. Stok saat
                            ini mengikuti lokasi yang dipilih dan selisih
                            dihitung otomatis.
                        </p>
                        <p class="text-muted-foreground mt-1 text-sm">Stok bertambah menggunakan modal barang tercatat, atau modal katalog saat stok kosong, tanpa tambahan pengiriman. Stok berkurang mengikuti metode HPP yang berlaku saat diproses.</p>
                    </div>
                    <div class="app-form-field">
                        <Label for="adjustment-product-search"
                            >Tambah Produk</Label
                        >
                        <ProductSearchCombobox
                            id="adjustment-product-search"
                            ref="productSearch"
                            v-model="selected"
                            :search-params="searchParams"
                            placeholder="Ketik nama, SKU, atau scan barcode"
                            autofocus
                        />
                        <InputError :message="form.errors.items" />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 text-left">Produk</th>
                                <th class="w-44 px-4 py-3 text-left">Satuan</th>
                                <th class="w-32 px-4 py-3 text-right">
                                    Stok Saat Ini
                                </th>
                                <th class="w-40 px-4 py-3 text-left">
                                    Stok Seharusnya
                                </th>
                                <th class="w-28 px-4 py-3 text-right">
                                    Selisih
                                </th>
                                <th class="w-36 px-4 py-3 text-right">
                                    Estimasi Nilai
                                </th>
                                <th class="w-14 px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(line, index) in form.items"
                                :key="line.key"
                                class="border-t"
                            >
                                <td class="px-4 py-3 align-top">
                                    <div
                                        class="flex min-w-0 items-center gap-3"
                                    >
                                        <span
                                            class="bg-muted text-muted-foreground grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg border"
                                        >
                                            <img
                                                v-if="line.product.image_url"
                                                :src="line.product.image_url"
                                                :alt="line.product.name"
                                                class="size-full object-cover"
                                            />
                                            <PackageOpen
                                                v-else
                                                class="size-4"
                                            />
                                        </span>
                                        <span class="min-w-0">
                                            <span
                                                class="block truncate font-semibold"
                                                >{{ line.product.name }}</span
                                            >
                                            <span
                                                class="text-muted-foreground block truncate text-xs"
                                                >{{ line.product.sku }}</span
                                            >
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <CustomSelect
                                        :model-value="line.product_unit_id"
                                        :options="unitOptions(line)"
                                        @update:model-value="
                                            (value) =>
                                                setUnit(line, String(value))
                                        "
                                    />
                                    <InputError
                                        :message="
                                            itemError(index, 'product_unit_id')
                                        "
                                    />
                                </td>
                                <td
                                    class="px-4 py-5 text-right align-top font-medium tabular-nums transition-opacity"
                                    :class="{ 'opacity-40': refreshingStock }"
                                >
                                    {{ formatQuantity(currentQuantity(line)) }}
                                    <span class="text-muted-foreground text-xs">
                                        {{ selectedUnit(line)?.abbreviation }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="relative">
                                        <Input
                                            v-model="line.new_quantity"
                                            type="number"
                                            min="0"
                                            step="any"
                                            class="pr-14 text-right tabular-nums"
                                            :aria-label="`Stok seharusnya ${line.product.name}`"
                                        />
                                        <span
                                            class="text-muted-foreground pointer-events-none absolute top-1/2 right-4 -translate-y-1/2 text-xs"
                                        >
                                            {{
                                                selectedUnit(line)?.abbreviation
                                            }}
                                        </span>
                                    </div>
                                    <InputError
                                        :message="
                                            itemError(index, 'new_quantity')
                                        "
                                    />
                                </td>
                                <td
                                    class="px-4 py-5 text-right align-top font-semibold tabular-nums"
                                    :class="changeClass(unitDifference(line))"
                                >
                                    {{
                                        unitDifference(line) === null
                                            ? '—'
                                            : signedQuantity(
                                                  unitDifference(line) ?? 0,
                                              )
                                    }}
                                </td>
                                <td
                                    class="px-4 py-5 text-right align-top tabular-nums"
                                    :class="changeClass(lineValue(line))"
                                >
                                    {{
                                        lineValue(line) === null
                                            ? '—'
                                            : signedCurrency(lineValue(line) ?? 0)
                                    }}
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        class="border-destructive/40 text-destructive hover:bg-destructive/5"
                                        :aria-label="`Hapus ${line.product.name}`"
                                        @click="removeLine(index)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="!form.items.length">
                                <td colspan="7" class="px-5 py-14 text-center">
                                    <PackageOpen
                                        class="text-muted-foreground mx-auto size-8"
                                    />
                                    <h3 class="mt-3 font-semibold">
                                        Belum ada produk
                                    </h3>
                                    <p
                                        class="text-muted-foreground mt-1 text-sm"
                                    >
                                        Gunakan pencarian di atas untuk
                                        menambahkan produk.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    class="app-card-body bg-card sticky bottom-0 z-30 flex flex-wrap items-center justify-between gap-4 rounded-b-xl"
                >
                    <div class="text-sm">
                        <p class="font-semibold">
                            {{ completedLines.length }} dari
                            {{ form.items.length }} produk terisi
                        </p>
                        <p
                            class="text-muted-foreground mt-1 flex flex-wrap items-center gap-x-4 gap-y-1"
                        >
                            <span class="inline-flex items-center gap-1">
                                <ArrowUp class="size-4 text-emerald-600" />
                                {{ increasedLines }} naik
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <ArrowDown class="size-4 text-red-600" />
                                {{ decreasedLines }} turun
                            </span>
                            <span>
                                Estimasi perubahan nilai
                                <strong
                                    class="tabular-nums"
                                    :class="changeClass(netValue)"
                                    >{{ signedCurrency(netValue) }}</strong
                                >
                            </span>
                        </p>
                    </div>
                    <div class="flex flex-col-reverse gap-2 sm:flex-row">
                        <Button variant="outline" as-child>
                            <Link href="/inventory/adjustments">Batal</Link>
                        </Button>
                        <Button
                            type="submit"
                            :disabled="form.processing || !canSubmit"
                        >
                            <Save class="size-4" />Simpan Penyesuaian
                        </Button>
                    </div>
                </div>
            </section>
        </form>
    </main>
</template>
