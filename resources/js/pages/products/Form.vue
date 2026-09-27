<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import { Plus, Save, Trash2 } from "@lucide/vue";
import { computed } from "vue";
import CustomSelect from "@/components/form/CustomSelect.vue";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { CurrencyInput } from "@/components/ui/currency-input";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

type Unit = {
    id?: number;
    name: string;
    abbreviation: string;
    conversion_quantity: number;
    price: number | null;
    barcode: string;
    is_base_unit: boolean;
    is_default_sale_unit: boolean;
    is_default_purchase_unit: boolean;
};
type Product = {
    id: number;
    name: string;
    sku: string;
    cost_price: number;
    product_category_id: number | null;
    minimum_stock: number;
    is_active: boolean;
    units: Unit[];
};
type ProductCategoryOption = {
    id: number;
    name: string;
    code: string;
    option_label: string;
};
const props = defineProps<{
    product: Product | null;
    categories: ProductCategoryOption[];
}>();
const blankUnit = (): Unit => ({
    name: "",
    abbreviation: "",
    conversion_quantity: 1,
    price: null,
    barcode: "",
    is_base_unit: false,
    is_default_sale_unit: false,
    is_default_purchase_unit: false,
});

const firstUnit = (): Unit => ({
    ...blankUnit(),
    name: "Piece",
    abbreviation: "PC",
    is_base_unit: true,
    is_default_sale_unit: true,
    is_default_purchase_unit: true,
});
const form = useForm({
    name: props.product?.name ?? "",
    sku: props.product?.sku ?? "",
    cost_price: props.product?.cost_price ?? null,
    product_category_id: props.product?.product_category_id
        ? String(props.product.product_category_id)
        : "",
    minimum_stock: props.product?.minimum_stock ?? 0,
    is_active: props.product?.is_active ?? true,
    units: props.product?.units.map((unit) => ({ ...unit })) ?? [firstUnit()],
});
const uncategorizedValue = "__uncategorized__";
const selectedCategory = computed({
    get: () => form.product_category_id || uncategorizedValue,
    set: (value: string) => {
        form.product_category_id = value === uncategorizedValue ? "" : value;
    },
});
const categoryOptions = computed(() => [
    { value: uncategorizedValue, label: "Tanpa kategori" },
    ...props.categories.map((category) => ({
        value: String(category.id),
        label: category.option_label,
    })),
]);
function addUnit() {
    form.units.push(blankUnit());
}
function removeUnit(index: number) {
    if (form.units.length > 1) form.units.splice(index, 1);
}
function choose(
    index: number,
    field: "is_base_unit" | "is_default_sale_unit" | "is_default_purchase_unit",
) {
    form.units.forEach((unit, unitIndex) => (unit[field] = unitIndex === index));
    if (field === "is_base_unit") form.units[index].conversion_quantity = 1;
}
function submit() {
    const options = { preserveScroll: true };
    if (props.product) form.put(`/products/${props.product.id}`, options);
    else form.post("/products", options);
}
const error = (index: number, field: keyof Unit) =>
    form.errors[`units.${index}.${field}` as keyof typeof form.errors];
defineOptions({
    layout: (pageProps: { product: Product | null }) => ({
        breadcrumbs: [
            { title: "Produk", href: "/products" },
            { title: pageProps.product ? "Edit produk" : "Tambah produk" },
        ],
    }),
});
</script>

<template>
    <Head :title="product ? `Edit ${product.name}` : 'Tambah produk'" />
    <main class="app-page">
        <header class="app-page-header sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="app-page-title">
                    {{ product ? `${product.name} - ${product.sku}` : "Tambah produk" }}
                </h1>
                <p class="text-muted-foreground mt-2">
                    {{
                        product
                            ? `Edit data produk, harga, barcode dan satuan`
                            : "Tambah produk baru"
                    }}
                </p>
            </div>
        </header>

        <form class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px]" @submit.prevent="submit">
            <div class="flex min-w-0 flex-col gap-6">
                <section class="app-card">
                    <div class="app-card-header">
                        <h2 class="font-semibold">Identitas produk</h2>
                    </div>
                    <div class="app-card-body grid gap-5 sm:grid-cols-2">
                        <div class="app-form-field sm:col-span-2">
                            <Label for="name" required>Nama produk</Label
                            ><Input
                                id="name"
                                v-model="form.name"
                                autocomplete="off"
                                required
                            /><InputError :message="form.errors.name" />
                        </div>
                        <div class="app-form-field">
                            <Label for="sku" required>SKU</Label>
                            <Input
                                id="sku"
                                v-model="form.sku"
                                class="uppercase"
                                autocomplete="off"
                                required
                            /><InputError :message="form.errors.sku" />
                        </div>
                        <div class="app-form-field">
                            <Label for="product-category">Kategori</Label>
                            <CustomSelect
                                id="product-category"
                                v-model="selectedCategory"
                                :options="categoryOptions"
                                placeholder="Tanpa kategori"
                                search-placeholder="Cari kategori…"
                                empty-text="Kategori tidak ditemukan."
                                :search-threshold="7"
                            />
                            <InputError :message="form.errors.product_category_id" />
                        </div>
                    </div>
                </section>

                <section class="app-card overflow-hidden">
                    <div class="app-card-header flex items-center justify-between gap-4">
                        <div>
                            <h2 class="font-semibold">Atur Harga, Satuan, & Barcode</h2>
                            <p class="text-muted-foreground mt-1 text-sm">
                                Gunakan satuan dasar sebagai acuan. Satuan lainnya ditentukan
                                berdasarkan jumlah satuan dasar di dalamnya.
                            </p>
                        </div>
                        <Button type="button" variant="outline" size="sm" @click="addUnit">
                            <Plus class="size-4" />Tambah Satuan
                        </Button>
                    </div>
                    <div class="divide-y">
                        <div
                            v-for="(unit, index) in form.units"
                            :key="unit.id ?? `new-${index}`"
                            class="p-5"
                        >
                            <div class="mb-4 flex items-center justify-between">
                                <h3 class="font-semibold">
                                    {{ unit.name || `Satuan ${index + 1}` }}
                                </h3>
                                <Button
                                    v-if="form.units.length > 1"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive"
                                    @click="removeUnit(index)"
                                >
                                    <Trash2 class="size-4" /> Hapus Satuan
                                </Button>
                            </div>
                            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                <div class="app-form-field">
                                    <Label :for="`unit-name-${index}`" required>Nama satuan</Label><Input
                                        :id="`unit-name-${index}`"
                                        v-model="unit.name"
                                        placeholder="Pcs / Karton"
                                        required
                                    />
                                    <InputError :message="error(index, 'name')" />
                                </div>
                                <div class="app-form-field">
                                    <Label :for="`abbr-${index}`" required>Singkatan</Label>
                                    <Input
                                        :id="`abbr-${index}`"
                                        v-model="unit.abbreviation"
                                        placeholder="pcs"
                                        required
                                    />
                                    <InputError :message="error(index, 'abbreviation')" />
                                </div>
                                <div class="app-form-field">
                                    <Label :for="`conversion-${index}`" required>Jumlah</Label>
                                    <Input
                                        :id="`conversion-${index}`"
                                        v-model="unit.conversion_quantity"
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        :disabled="unit.is_base_unit"
                                        required
                                    />
                                    <InputError :message="error(index, 'conversion_quantity')" />
                                </div>
                                <div class="app-form-field">
                                    <Label :for="`price-${index}`" required>Harga jual</Label>
                                    <CurrencyInput
                                        :id="`price-${index}`"
                                        v-model="unit.price"
                                        required
                                    />
                                    <InputError :message="error(index, 'price')" />
                                </div>
                                <div class="app-form-field md:col-span-2">
                                    <Label :for="`barcode-${index}`">Barcode</Label>
                                    <Input
                                        :id="`barcode-${index}`"
                                        v-model="unit.barcode"
                                        inputmode="numeric"
                                        placeholder="Opsional"
                                    />
                                    <InputError :message="error(index, 'barcode')" />
                                </div>
                                <div class="flex flex-wrap items-center gap-x-5 gap-y-3 pt-1 md:col-span-2">
                                    <label class="flex cursor-pointer items-center gap-2 text-sm">
                                        <Checkbox
                                            :model-value="unit.is_base_unit"
                                            @update:model-value="choose(index, 'is_base_unit')"
                                        />
                                        Satuan Dasar
                                    </label>
                                    <label class="flex cursor-pointer items-center gap-2 text-sm">
                                        <Checkbox
                                            :model-value="unit.is_default_sale_unit"
                                            @update:model-value="choose(index, 'is_default_sale_unit')"
                                        />
                                        Unit Penjualan Utama
                                    </label>
                                    <label class="flex cursor-pointer items-center gap-2 text-sm">
                                        <Checkbox
                                            :model-value="unit.is_default_purchase_unit"
                                            @update:model-value="choose(index, 'is_default_purchase_unit')"
                                        />
                                        Unit Pembelian Utama
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <InputError class="px-5 pb-5" :message="form.errors.units" />
                </section>
            </div>

            <aside class="app-card h-fit p-5 xl:sticky xl:top-6">
                <h2 class="font-semibold">Pengaturan stok</h2>
                <div class="app-form-stack mt-5">
                    <div class="app-form-field">
                        <Label for="cost-price" required>Harga modal</Label>
                        <CurrencyInput
                            id="cost-price"
                            v-model="form.cost_price"
                            required
                        />
                        <InputError :message="form.errors.cost_price" />
                        <p class="text-muted-foreground text-xs">
                            Harga beli default per satuan dasar. Dipakai untuk mengisi penerimaan stok.
                        </p>
                    </div>
                    <div class="app-form-field">
                        <Label for="minimum-stock" required>Batas stok minimum</Label
                        ><Input
                            id="minimum-stock"
                            v-model="form.minimum_stock"
                            type="number"
                            min="0"
                            step="0.0001"
                            required
                        /><InputError :message="form.errors.minimum_stock" />
                        <p class="text-muted-foreground text-xs">
                            Peringatan dihitung dalam satuan dasar.
                        </p>
                    </div>
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-4">
                        <Checkbox v-model="form.is_active" class="mt-0.5" />
                        <span>
                            <span class="block text-sm font-medium">Tampilkan di Kasir</span>
                            <span class="text-muted-foreground mt-1 block text-xs leading-5">
                                Aktifkan agar produk dapat dijual di kasir.
                            </span>
                        </span>
              
                    </label>
                    <Button type="submit" :disabled="form.processing">
                        <Save class="size-4" />
                        {{ form.processing ? "Menyimpan…" : "Simpan Produk" }}
                    </Button>
                </div>
            </aside>
        </form>
    </main>
</template>
