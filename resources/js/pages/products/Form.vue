<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Barcode,
    ImagePlus,
    Layers,
    Package,
    Plus,
    Save,
    Trash2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import ProductImageCropModal, {
    type ProductImageCrop,
} from '@/components/modal/Products/ProductImageCropModal.vue';
import ProductBarcodesCard from '@/components/products/ProductBarcodesCard.vue';
import ProductUnitsCard from '@/components/products/ProductUnitsCard.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type {
    ProductBarcodeRow,
    ProductFormData,
    ProductUnitRow,
} from '@/types';

type ProductCategoryOption = {
    id: number;
    name: string;
    code: string;
    option_label: string;
};

type CreateProductUnit = {
    client_id: number;
    name: string;
    abbreviation: string;
    conversion_quantity: number | string;
    price: number | null;
    price_wholesale: number | null;
    is_default_sale_unit: boolean;
    is_default_purchase_unit: boolean;
    allows_decimal_quantity: boolean;
    barcode: string;
};

let nextUnitId = 1;

function newUnit(base = false): CreateProductUnit {
    return {
        client_id: nextUnitId++,
        name: base ? 'Piece' : '',
        abbreviation: base ? 'PC' : '',
        conversion_quantity: base ? 1 : '',
        price: null,
        price_wholesale: null,
        is_default_sale_unit: base,
        is_default_purchase_unit: base,
        allows_decimal_quantity: false,
        barcode: '',
    };
}
const props = withDefaults(
    defineProps<{
        product: ProductFormData | null;
        units?: ProductUnitRow[];
        barcodes?: ProductBarcodeRow[];
        categories: ProductCategoryOption[];
    }>(),
    { product: null, units: () => [], barcodes: () => [] },
);

const form = useForm({
    name: props.product?.name ?? '',
    sku: props.product?.sku ?? '',
    cost_price: props.product?.cost_price ?? null,
    product_category_id: props.product?.product_category_id
        ? String(props.product.product_category_id)
        : '',
    minimum_stock: props.product?.minimum_stock ?? 0,
    is_active: props.product?.is_active ?? true,
    image: null as File | null,
    image_crop: null as ProductImageCrop | null,
    remove_image: false,
    units: [newUnit(true)],
});
const imageInput = ref<HTMLInputElement | null>(null);
const pendingImage = ref<File | null>(null);
const cropSourceUrl = ref('');
const croppedPreviewUrl = ref('');
const cropOpen = ref(false);
const imagePreview = computed(
    () =>
        croppedPreviewUrl.value ||
        (!form.remove_image ? props.product?.image_url : '') ||
        '',
);

function releaseObjectUrl(url: string): void {
    if (url.startsWith('blob:')) URL.revokeObjectURL(url);
}

function chooseImage(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    releaseObjectUrl(cropSourceUrl.value);
    pendingImage.value = file;
    cropSourceUrl.value = URL.createObjectURL(file);
    cropOpen.value = true;
}

function applyImageCrop(value: {
    coordinates: ProductImageCrop;
    preview: File;
}): void {
    if (!pendingImage.value) return;
    releaseObjectUrl(croppedPreviewUrl.value);
    croppedPreviewUrl.value = URL.createObjectURL(value.preview);
    form.image = pendingImage.value;
    form.image_crop = value.coordinates;
    form.remove_image = false;
    form.clearErrors('image', 'image_crop');
}

function removeImage(): void {
    releaseObjectUrl(croppedPreviewUrl.value);
    croppedPreviewUrl.value = '';
    pendingImage.value = null;
    form.image = null;
    form.image_crop = null;
    form.remove_image = Boolean(props.product?.image_url);
}

onBeforeUnmount(() => {
    releaseObjectUrl(cropSourceUrl.value);
    releaseObjectUrl(croppedPreviewUrl.value);
});
const uncategorizedValue = '__uncategorized__';
const selectedCategory = computed({
    get: () => form.product_category_id || uncategorizedValue,
    set: (value: string) => {
        form.product_category_id = value === uncategorizedValue ? '' : value;
    },
});
const categoryOptions = computed(() => [
    { value: uncategorizedValue, label: 'Tanpa kategori' },
    ...props.categories.map((category) => ({
        value: String(category.id),
        label: category.option_label,
    })),
]);
const baseUnit = computed(
    () => props.product?.base_unit ?? form.units[0]?.name.trim(),
);
const baseUnitAbbreviation = computed(
    () => form.units[0]?.abbreviation.trim() || form.units[0]?.name.trim(),
);

function addUnit(): void {
    form.units.push(newUnit());
}

function removeUnit(index: number): void {
    const [removed] = form.units.splice(index, 1);
    if (removed.is_default_sale_unit) {
        form.units[0].is_default_sale_unit = true;
    }
    if (removed.is_default_purchase_unit) {
        form.units[0].is_default_purchase_unit = true;
    }
}

function setDefaultUnit(
    role: 'is_default_sale_unit' | 'is_default_purchase_unit',
    selectedIndex: number,
): void {
    form.units.forEach((unit, index) => {
        unit[role] = index === selectedIndex;
    });
}

function unitError(
    index: number,
    field: keyof Omit<CreateProductUnit, 'client_id'>,
): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `units.${index}.${field}`
    ];
}

const page = usePage();
const requestedTab = new URLSearchParams(page.url.split('?')[1]).get('tab');
const activeTab = ref(
    props.product && (requestedTab === 'units' || requestedTab === 'barcodes')
        ? requestedTab
        : 'detail',
);

watch(activeTab, (tab) => {
    const [path, query] = page.url.split('?');
    const params = new URLSearchParams(query);
    if (tab === 'detail') params.delete('tab');
    else params.set('tab', tab);
    const search = params.toString();

    router.replace({
        url: search ? `${path}?${search}` : path,
        preserveState: true,
        preserveScroll: true,
    });
});

function submit(): void {
    const options = { preserveScroll: true };
    if (props.product) {
        form.transform(({ units: _units, ...data }) => ({
            ...data,
            _method: 'put',
        })).post(`/products/${props.product.id}`, options);
    } else {
        form.transform((data) => ({
            ...data,
            units: data.units.map(
                ({ client_id: _clientId, ...unit }, index) => ({
                    ...unit,
                    conversion_quantity:
                        index === 0 ? 1 : unit.conversion_quantity,
                }),
            ),
        })).post('/products', options);
    }
}
defineOptions({
    layout: (pageProps: { product: ProductFormData | null }) => ({
        breadcrumbs: [
            { title: 'Produk', href: '/products' },
            { title: pageProps.product ? 'Edit produk' : 'Tambah produk' },
        ],
    }),
});
</script>

<template>
    <Head :title="product ? `Edit ${product.name}` : 'Tambah produk'" />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">
                {{ product ? product.name : 'Tambah produk' }}
            </h1>
            <p
                v-if="product"
                class="text-muted-foreground mt-2 flex flex-wrap items-center gap-2"
            >
                <span
                    class="bg-muted text-foreground rounded-md px-2 py-0.5 text-sm"
                    >{{ product.sku }}</span
                >
            </p>
            <p v-else class="text-muted-foreground mt-2">
                Isi data produk, lalu tambahkan semua satuan, harga, dan barcode sebelum menyimpan.
            </p>
        </header>

        <Tabs v-model="activeTab">
            <TabsList aria-label="Bagian produk">
                <TabsTrigger value="detail">
                    <Package />Detail
                    <span
                        v-if="product && form.isDirty"
                        class="rounded-md border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-[11px] font-medium text-amber-700"
                        >Belum disimpan</span
                    >
                </TabsTrigger>
                <TabsTrigger
                    value="units"
                    :disabled="!product"
                    :title="product ? undefined : 'Simpan produk dulu'"
                >
                    <Layers />Satuan & Harga
                    <span
                        v-if="product"
                        class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                        >{{ units.length }}</span
                    >
                </TabsTrigger>
                <TabsTrigger
                    value="barcodes"
                    :disabled="!product"
                    :title="product ? undefined : 'Simpan produk dulu'"
                >
                    <Barcode />Barcode
                    <span
                        v-if="product"
                        class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                        >{{ barcodes.length }}</span
                    >
                </TabsTrigger>
            </TabsList>

            <TabsContent value="detail">
                <form class="app-card divide-y" @submit.prevent="submit">
                    <section class="app-card-body flex flex-col gap-5">
                        <div>
                            <h2 class="font-semibold">Informasi produk</h2>
                        </div>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div class="app-form-field sm:col-span-2">
                                <Label for="name" required>Nama produk</Label>
                                <Input
                                    id="name"
                                    v-model="form.name"
                                    autocomplete="off"
                                    required
                                />
                                <InputError :message="form.errors.name" />
                            </div>
                            <div class="app-form-field">
                                <Label for="sku" required>SKU</Label>
                                <Input
                                    id="sku"
                                    v-model="form.sku"
                                    class="uppercase"
                                    autocomplete="off"
                                    required
                                />
                                <InputError :message="form.errors.sku" />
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
                                <InputError
                                    :message="form.errors.product_category_id"
                                />
                            </div>
                        </div>
                    </section>

                    <section
                        v-if="!product"
                        class="app-card-body flex flex-col gap-5"
                    >
                        <div>
                            <h2 class="font-semibold">Satuan & Harga</h2>
                            <p class="text-muted-foreground mt-1 text-sm">
                                Satuan pertama menjadi dasar perhitungan stok.
                                Tambahkan kemasan lain seperti Dus atau Renceng
                                beserta harga dan barcode masing-masing.
                            </p>
                        </div>
                        <InputError :message="form.errors.units" />
                        <div class="grid gap-4">
                            <article
                                v-for="(unit, index) in form.units"
                                :key="unit.client_id"
                                class="overflow-hidden rounded-xl border"
                            >
                                <header
                                    class="bg-muted/35 flex items-center justify-between gap-3 border-b px-4 py-3"
                                >
                                    <div class="min-w-0">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <h3 class="font-medium">
                                                {{
                                                    index === 0
                                                        ? 'Satuan dasar'
                                                        : `Satuan ${index + 1}`
                                                }}
                                            </h3>
                                            <span
                                                v-if="index === 0"
                                                class="border-primary/25 bg-primary/10 text-primary rounded-md border px-2 py-0.5 text-xs font-medium"
                                            >
                                                Dasar stok
                                            </span>
                                        </div>
                                        <p
                                            class="text-muted-foreground mt-0.5 truncate text-xs"
                                        >
                                            {{
                                                index === 0
                                                    ? 'Nilai stok dan harga modal dihitung dalam satuan ini.'
                                                    : `Tentukan isi dalam ${baseUnitAbbreviation || 'satuan dasar'}.`
                                            }}
                                        </p>
                                    </div>
                                    <Button
                                        v-if="index > 0"
                                        type="button"
                                        variant="outline"
                                        size="icon-sm"
                                        class="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                        :aria-label="`Hapus satuan ${index + 1}`"
                                        @click="removeUnit(index)"
                                    >
                                        <Trash2 />
                                    </Button>
                                </header>

                                <div
                                    class="grid gap-5 p-4 sm:grid-cols-2 lg:grid-cols-6"
                                >
                                    <div class="app-form-field lg:col-span-3">
                                        <Label
                                            :for="`unit-${index}-name`"
                                            required
                                            >Nama satuan</Label
                                        >
                                        <Input
                                            :id="`unit-${index}-name`"
                                            v-model="unit.name"
                                            :placeholder="
                                                index === 0 ? 'Piece' : 'Dus'
                                            "
                                            autocomplete="off"
                                            required
                                        />
                                        <InputError
                                            :message="unitError(index, 'name')"
                                        />
                                    </div>
                                    <div class="app-form-field lg:col-span-3">
                                        <Label
                                            :for="`unit-${index}-abbreviation`"
                                            required
                                            >Singkatan</Label
                                        >
                                        <Input
                                            :id="`unit-${index}-abbreviation`"
                                            v-model="unit.abbreviation"
                                            :placeholder="
                                                index === 0 ? 'PC' : 'DUS'
                                            "
                                            autocomplete="off"
                                            required
                                        />
                                        <InputError
                                            :message="
                                                unitError(index, 'abbreviation')
                                            "
                                        />
                                    </div>
                                    <div
                                        v-if="index > 0"
                                        class="app-form-field lg:col-span-2"
                                    >
                                        <Label
                                            :for="`unit-${index}-conversion`"
                                            required
                                            >Isi satuan</Label
                                        >
                                        <div class="relative">
                                            <Input
                                                :id="`unit-${index}-conversion`"
                                                v-model="
                                                    unit.conversion_quantity
                                                "
                                                type="number"
                                                min="0.0001"
                                                step="0.0001"
                                                class="pr-20"
                                                required
                                            />
                                            <span
                                                class="text-muted-foreground pointer-events-none absolute inset-y-0 right-4 flex max-w-16 items-center truncate text-sm"
                                            >
                                                {{ baseUnitAbbreviation }}
                                            </span>
                                        </div>
                                        <InputError
                                            :message="
                                                unitError(
                                                    index,
                                                    'conversion_quantity',
                                                )
                                            "
                                        />
                                    </div>
                                    <div
                                        class="app-form-field"
                                        :class="
                                            index === 0
                                                ? 'lg:col-span-3'
                                                : 'lg:col-span-2'
                                        "
                                    >
                                        <Label
                                            :for="`unit-${index}-price`"
                                            required
                                            >Harga Jual</Label
                                        >
                                        <CurrencyInput
                                            :id="`unit-${index}-price`"
                                            v-model="unit.price"
                                            required
                                        />
                                        <InputError
                                            :message="unitError(index, 'price')"
                                        />
                                    </div>
                                    <div
                                        class="app-form-field"
                                        :class="
                                            index === 0
                                                ? 'lg:col-span-3'
                                                : 'lg:col-span-2'
                                        "
                                    >
                                        <Label
                                            :for="`unit-${index}-wholesale-price`"
                                            required
                                            >Harga Grosir</Label
                                        >
                                        <CurrencyInput
                                            :id="`unit-${index}-wholesale-price`"
                                            v-model="unit.price_wholesale"
                                            required
                                        />
                                        <InputError
                                            :message="
                                                unitError(
                                                    index,
                                                    'price_wholesale',
                                                )
                                            "
                                        />
                                    </div>
                                    <div class="app-form-field lg:col-span-6">
                                        <Label :for="`unit-${index}-barcode`"
                                            >Barcode</Label
                                        >
                                        <Input
                                            :id="`unit-${index}-barcode`"
                                            v-model="unit.barcode"
                                            class="font-mono"
                                            inputmode="numeric"
                                            autocomplete="off"
                                            placeholder="Opsional — scan atau ketik barcode kemasan"
                                            @keydown.enter.prevent
                                        />
                                        <InputError
                                            :message="
                                                unitError(index, 'barcode')
                                            "
                                        />
                                    </div>
                                </div>

                                <div
                                    class="grid gap-2 border-t p-4 sm:grid-cols-3"
                                >
                                    <label
                                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3"
                                        :class="
                                            unit.is_default_sale_unit
                                                ? 'border-primary/40 bg-primary/5'
                                                : ''
                                        "
                                    >
                                        <input
                                            type="radio"
                                            name="default-sale-unit"
                                            class="text-primary focus:ring-primary mt-0.5 size-4"
                                            :checked="unit.is_default_sale_unit"
                                            @change="
                                                setDefaultUnit(
                                                    'is_default_sale_unit',
                                                    index,
                                                )
                                            "
                                        />
                                        <span>
                                            <span
                                                class="block text-sm font-medium"
                                                >Penjualan Utama</span
                                            >
                                            <span
                                                class="text-muted-foreground mt-0.5 block text-xs leading-5"
                                                >Dipilih otomatis saat
                                                menjual.</span
                                            >
                                        </span>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3"
                                        :class="
                                            unit.is_default_purchase_unit
                                                ? 'border-primary/40 bg-primary/5'
                                                : ''
                                        "
                                    >
                                        <input
                                            type="radio"
                                            name="default-purchase-unit"
                                            class="text-primary focus:ring-primary mt-0.5 size-4"
                                            :checked="
                                                unit.is_default_purchase_unit
                                            "
                                            @change="
                                                setDefaultUnit(
                                                    'is_default_purchase_unit',
                                                    index,
                                                )
                                            "
                                        />
                                        <span>
                                            <span
                                                class="block text-sm font-medium"
                                                >Pembelian Utama</span
                                            >
                                            <span
                                                class="text-muted-foreground mt-0.5 block text-xs leading-5"
                                                >Dipilih otomatis saat menerima
                                                stok.</span
                                            >
                                        </span>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3"
                                        :class="
                                            unit.allows_decimal_quantity
                                                ? 'border-primary/40 bg-primary/5'
                                                : ''
                                        "
                                    >
                                        <Checkbox
                                            v-model="
                                                unit.allows_decimal_quantity
                                            "
                                            class="mt-0.5"
                                        />
                                        <span>
                                            <span
                                                class="block text-sm font-medium"
                                                >Bisa dijual desimal</span
                                            >
                                            <span
                                                class="text-muted-foreground mt-0.5 block text-xs leading-5"
                                                >Untuk berat seperti 2,5
                                                kg.</span
                                            >
                                        </span>
                                    </label>
                                </div>
                            </article>

                            <Button
                                type="button"
                                variant="outline"
                                size="field"
                                class="border-dashed"
                                @click="addUnit"
                            >
                                <Plus />
                                Tambah satuan lain
                            </Button>
                        </div>
                    </section>
                    <section class="app-card-body flex flex-col gap-5">
                        <h2 class="font-semibold">Gambar produk</h2>
                        <div
                            class="flex flex-col gap-5 sm:flex-row sm:items-center"
                        >
                            <div
                                class="size-40 shrink-0 overflow-hidden rounded-lg border bg-slate-50"
                            >
                                <img
                                    v-if="imagePreview"
                                    :src="imagePreview"
                                    :alt="`Gambar ${form.name || 'produk'}`"
                                    class="size-full object-cover"
                                />
                                <div
                                    v-else
                                    class="text-muted-foreground flex size-full flex-col items-center justify-center gap-2 p-4 text-center"
                                >
                                    <ImagePlus class="size-8" />
                                    <span class="text-sm"
                                        >Belum ada gambar</span
                                    >
                                </div>
                            </div>
                            <div class="flex flex-col gap-3">
                                <input
                                    ref="imageInput"
                                    class="sr-only"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    @change="chooseImage"
                                />
                                <div class="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="imageInput?.click()"
                                    >
                                        {{
                                            imagePreview
                                                ? 'Ganti gambar'
                                                : 'Pilih gambar'
                                        }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        :disabled="!imagePreview"
                                        @click="removeImage"
                                    >
                                        Hapus
                                    </Button>
                                </div>
                                <p
                                    class="text-muted-foreground text-xs leading-5"
                                >
                                    JPG, PNG, atau WebP. Maksimal 10 MB dan
                                    minimal 256×256 piksel.
                                </p>
                                <InputError
                                    :message="
                                        form.errors.image ||
                                        form.errors.image_crop
                                    "
                                />
                            </div>
                        </div>
                    </section>

                    <section class="app-card-body flex flex-col gap-5">
                        <h2 class="font-semibold">Harga Modal & Stok</h2>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div class="app-form-field">
                                <Label for="cost-price" required
                                    >Harga Modal</Label
                                >
                                <CurrencyInput
                                    id="cost-price"
                                    v-model="form.cost_price"
                                    required
                                />
                                <InputError :message="form.errors.cost_price" />
                                <p class="text-muted-foreground text-xs">
                                    Harga beli per satuan dasar. Dipakai untuk
                                    mengisi Stock Receiving.
                                </p>
                            </div>
                            <div class="app-form-field">
                                <Label for="minimum-stock" required
                                    >Batas Stok Minimum</Label
                                >
                                <div class="relative">
                                    <Input
                                        id="minimum-stock"
                                        v-model="form.minimum_stock"
                                        type="number"
                                        min="0"
                                        step="0.0001"
                                        class="pr-24"
                                        required
                                    />
                                    <span
                                        v-if="baseUnit"
                                        class="text-muted-foreground pointer-events-none absolute inset-y-0 right-4 flex max-w-20 items-center truncate text-sm"
                                        >{{ baseUnit }}</span
                                    >
                                </div>
                                <InputError
                                    :message="form.errors.minimum_stock"
                                />
                                <p class="text-muted-foreground text-xs">
                                    Peringatan muncul saat stok di bawah batas
                                    ini.
                                </p>
                            </div>
                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 sm:col-span-2"
                            >
                                <Checkbox
                                    v-model="form.is_active"
                                    class="mt-0.5"
                                />
                                <span>
                                    <span class="block text-sm font-medium"
                                        >Produk Aktif</span
                                    >
                                    <span
                                        class="text-muted-foreground mt-1 block text-xs leading-5"
                                    >
                                        Aktifkan agar produk dapat dijual
                                        dikasir.
                                    </span>
                                </span>
                            </label>
                        </div>
                    </section>

                    <div
                        class="app-card-body flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end"
                    >
                        <p
                            v-if="product && form.isDirty"
                            class="text-sm font-medium text-amber-700"
                        >
                            Ada perubahan data produk yang belum disimpan.
                        </p>
                        <Button type="submit" :disabled="form.processing">
                            <Save class="size-4" />
                            {{
                                form.processing
                                    ? 'Menyimpan…'
                                    : product
                                      ? 'Simpan produk'
                                      : 'Buat Produk'
                            }}
                        </Button>
                    </div>
                </form>
            </TabsContent>

            <template v-if="product">
                <TabsContent value="units">
                    <ProductUnitsCard
                        :product-id="product.id"
                        :base-unit="product.base_unit"
                        :units="units"
                    />
                </TabsContent>
                <TabsContent value="barcodes">
                    <ProductBarcodesCard
                        :product-id="product.id"
                        :units="units"
                        :barcodes="barcodes"
                    />
                </TabsContent>
            </template>
        </Tabs>

        <ProductImageCropModal
            v-model:open="cropOpen"
            :image-src="cropSourceUrl"
            :original-file-name="pendingImage?.name ?? 'produk'"
            @crop="applyImageCrop"
        />
    </main>
</template>
