<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Boxes,
    CircleCheck,
    CircleOff,
    Tags,
    ChevronLeft,
    ChevronRight,
    EllipsisVertical,
    Pencil,
    Plus,
    Search,
    Trash2,
    X,
    ImageOff,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Product = {
    id: number;
    name: string;
    sku: string;
    barcode_display: string;
    category_display: string;
    category_code: string | null;
    sale_price_label: string;
    wholesale_price_label: string;
    is_active: boolean;
    status_label: string;
    image_url: string | null;
};
type Category = {
    id: number;
    name: string;
    code: string;
    option_label: string;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    products: {
        data: Product[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string; category?: string; status?: string };
    categories: Category[];
    statusOptions: Array<{ value: string; label: string }>;
}>();
const filters = reactive({
    search: props.filters.search ?? '',
    category: props.filters.category ?? 'all',
    status: props.filters.status ?? 'all',
});
const categoryOptions = computed(() => [
    { value: 'all', label: 'Semua kategori' },
    { value: 'none', label: 'Tanpa kategori' },
    ...props.categories.map((category) => ({
        value: String(category.id),
        label: category.option_label,
    })),
]);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Produk', href: '/products' }] },
});

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}
function applyFilters(): void {
    router.get(
        '/products',
        {
            search: filters.search || undefined,
            category: filters.category === 'all' ? undefined : filters.category,
            status: filters.status === 'all' ? undefined : filters.status,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function resetFilters(): void {
    filters.search = '';
    filters.category = 'all';
    filters.status = 'all';
    applyFilters();
}
async function deleteProduct(product: Product): Promise<void> {
    const confirmed = await confirmDialog({
        title: `Hapus ${product.name}?`,
        description: 'Riwayat transaksi tetap tersimpan.',
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) {
        return;
    }

    router.delete(`/products/${product.id}`);
}

const selectedIds = ref<number[]>([]);
const bulkProcessing = ref(false);
const selectedProducts = computed(() =>
    props.products.data.filter((product) =>
        selectedIds.value.includes(product.id),
    ),
);
const pageSelection = computed<boolean | 'indeterminate'>(() => {
    if (!selectedIds.value.length) return false;
    return selectedIds.value.length === props.products.data.length
        ? true
        : 'indeterminate';
});
const canActivate = computed(() =>
    selectedProducts.value.some((product) => !product.is_active),
);
const canDeactivate = computed(() =>
    selectedProducts.value.some((product) => product.is_active),
);

watch(
    () => props.products.data,
    () => {
        selectedIds.value = [];
    },
);

function isSelected(product: Product): boolean {
    return selectedIds.value.includes(product.id);
}
function toggleProduct(product: Product, checked: boolean): void {
    selectedIds.value = checked
        ? [...selectedIds.value, product.id]
        : selectedIds.value.filter((id) => id !== product.id);
}
function togglePage(checked: boolean | 'indeterminate'): void {
    selectedIds.value =
        checked === true
            ? props.products.data.map((product) => product.id)
            : [];
}
function clearSelection(): void {
    selectedIds.value = [];
}
function bulkRequestOptions() {
    return {
        preserveScroll: true,
        onStart: () => {
            bulkProcessing.value = true;
        },
        onFinish: () => {
            bulkProcessing.value = false;
        },
        onError: (errors: Record<string, string>) => {
            toast.error(
                Object.values(errors)[0] ?? 'Produk belum dapat diproses.',
            );
        },
    };
}
function setActive(productIds: number[], active: boolean): void {
    router.patch(
        '/products/bulk-status',
        { product_ids: productIds, is_active: active },
        bulkRequestOptions(),
    );
}
async function deleteSelected(): Promise<void> {
    const confirmed = await confirmDialog({
        title: `Hapus ${selectedIds.value.length} produk?`,
        description:
            'Produk tidak lagi muncul di kasir. Riwayat transaksi tetap tersimpan.',
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) {
        return;
    }

    router.delete('/products/bulk', {
        data: { product_ids: selectedIds.value },
        ...bulkRequestOptions(),
    });
}
function printLabels(productIds: number[]): void {
    router.get('/label-printing', { products: productIds });
}
</script>
<template>
    <Head title="Produk" />
    <main class="app-page" :class="{ 'pb-24': selectedIds.length > 0 }">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Produk</h1>
                <p class="text-muted-foreground mt-2">
                    Kelola satuan, barcode, harga jual, dan harga modal.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline"
                    ><Link href="/label-printing"
                        ><Tags class="size-4" />Cetak Label</Link
                    ></Button
                >
                <Button as-child
                    ><Link href="/products/create"
                        ><Plus class="size-4" />Tambah produk</Link
                    ></Button
                >
            </div>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 md:grid-cols-[minmax(220px,1fr)_220px_160px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Label for="product-search" class="sr-only">Cari</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="product-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Nama, SKU, atau barcode"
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
                <div>
                    <Label for="status-filter" class="sr-only">Status</Label>
                    <CustomSelect
                        id="status-filter"
                        v-model="filters.status"
                        :options="statusOptions"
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
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="w-12 px-5 py-2.5">
                                <Checkbox
                                    :model-value="pageSelection"
                                    :disabled="!products.data.length"
                                    aria-label="Pilih semua produk di halaman ini"
                                    @update:model-value="togglePage"
                                />
                            </th>
                            <th class="w-16 px-3 py-2.5 text-left">Foto</th>
                            <th class="px-3 py-2.5 text-left">SKU</th>
                            <th class="px-5 py-2.5 text-left">Nama</th>
                            <th class="px-5 py-2.5 text-left">Kategori</th>
                            <th class="px-5 py-2.5 text-left">Barcode</th>
                            <th class="px-5 py-2.5 text-right">Harga Ecer</th>
                            <th class="px-5 py-2.5 text-right">Harga Grosir</th>
                            <th class="w-16 px-5 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="product in products.data"
                            :key="product.id"
                            class="border-t"
                            :class="
                                isSelected(product)
                                    ? 'bg-primary/5'
                                    : 'hover:bg-muted/30'
                            "
                        >
                            <td class="px-5 py-2">
                                <Checkbox
                                    :model-value="isSelected(product)"
                                    :aria-label="`Pilih ${product.name}`"
                                    @update:model-value="
                                        toggleProduct(product, $event === true)
                                    "
                                />
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    class="bg-muted grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg border"
                                >
                                    <img
                                        v-if="product.image_url"
                                        :src="product.image_url"
                                        :alt="product.name"
                                        class="size-full object-cover"
                                    />
                                    <ImageOff
                                        v-else
                                        class="text-muted-foreground size-4"
                                    />
                                </span>
                            </td>
                            <td class="px-3 py-2 font-medium whitespace-nowrap">
                                {{ product.sku }}
                            </td>
                            <td class="px-5 py-2">
                                <div class="flex items-center gap-3">
                                    <span class="font-medium">{{
                                        product.name
                                    }}</span>
                                    <span
                                        v-if="!product.is_active"
                                        class="inline-flex shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                        >{{ product.status_label }}</span
                                    >
                                </div>
                            </td>
                            <td class="px-5 py-2 whitespace-nowrap">
                                <span
                                    v-if="product.category_code"
                                    class="font-medium"
                                    >{{ product.category_code }}</span
                                >
                                -
                                {{ product.category_display }}
                            </td>
                            <td class="px-5 py-2 whitespace-nowrap">
                                {{ product.barcode_display }}
                            </td>
                            <td
                                class="px-5 py-2 text-right font-semibold whitespace-nowrap"
                            >
                                {{ product.sale_price_label }}
                            </td>
                            <td
                                class="px-5 py-2 text-right font-semibold whitespace-nowrap"
                            >
                                {{ product.wholesale_price_label }}
                            </td>
                            <td class="px-5 py-1.5">
                                <div class="flex justify-end">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                :aria-label="`Aksi untuk ${product.name}`"
                                                ><EllipsisVertical
                                            /></Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="end"
                                            class="w-44 rounded-lg"
                                        >
                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="`/products/${product.id}/edit`"
                                                    class="cursor-pointer"
                                                    ><Pencil />Edit</Link
                                                >
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="
                                                    setActive(
                                                        [product.id],
                                                        !product.is_active,
                                                    )
                                                "
                                            >
                                                <template
                                                    v-if="product.is_active"
                                                    ><CircleOff />Nonaktifkan</template
                                                >
                                                <template v-else
                                                    ><CircleCheck />Aktifkan</template
                                                >
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="
                                                    printLabels([product.id])
                                                "
                                            >
                                                <Tags />Cetak label
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                class="cursor-pointer"
                                                @select="deleteProduct(product)"
                                            >
                                                <Trash2 />Hapus
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!products.data.length">
                            <td
                                colspan="9"
                                class="text-muted-foreground px-5 py-16 text-center"
                            >
                                <Boxes class="mx-auto mb-3 size-8" />
                                {{
                                    filters.search || filters.category !== 'all'
                                        ? 'Produk tidak ditemukan'
                                        : 'Belum ada produk'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="products.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ products.from }}–{{ products.to }} dari
                    {{ products.total }} produk
                </p>
                <div v-if="products.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in products.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        :class="link.active && 'border-primary text-primary'"
                        ><Link v-if="link.url" :href="link.url" preserve-scroll
                            ><ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4" /><ChevronRight
                                v-else-if="isNextLink(link.label)"
                                class="size-4" /><span
                                v-else
                                v-html="link.label" /></Link
                        ><span v-else
                            ><ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4" /><ChevronRight
                                v-else
                                class="size-4" /></span
                    ></Button>
                </div>
            </div>
        </section>

        <Transition
            enter-active-class="motion-safe:transition motion-safe:duration-200"
            enter-from-class="translate-y-4 opacity-0"
            leave-active-class="motion-safe:transition motion-safe:duration-150"
            leave-to-class="translate-y-4 opacity-0"
        >
            <div
                v-if="selectedIds.length"
                class="pointer-events-none fixed inset-x-0 bottom-6 z-40 flex justify-center px-4"
            >
                <div
                    role="toolbar"
                    aria-label="Aksi untuk produk terpilih"
                    class="bg-card pointer-events-auto flex flex-wrap items-center justify-center gap-2 rounded-xl border p-2 pl-4 shadow-lg"
                >
                    <p class="text-sm font-semibold whitespace-nowrap">
                        {{ selectedIds.length }} produk dipilih
                    </p>
                    <span class="bg-border mx-1 h-6 w-px" aria-hidden="true" />
                    <Button
                        v-if="canActivate"
                        variant="outline"
                        size="sm"
                        :disabled="bulkProcessing"
                        @click="setActive(selectedIds, true)"
                        ><CircleCheck />Aktifkan</Button
                    >
                    <Button
                        v-if="canDeactivate"
                        variant="outline"
                        size="sm"
                        :disabled="bulkProcessing"
                        @click="setActive(selectedIds, false)"
                        ><CircleOff />Nonaktifkan</Button
                    >
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="bulkProcessing"
                        @click="printLabels(selectedIds)"
                        ><Tags />Cetak label</Button
                    >
                    <Button
                        variant="outline"
                        size="sm"
                        class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                        :disabled="bulkProcessing"
                        @click="deleteSelected"
                        ><Trash2 />Hapus</Button
                    >
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Batalkan pilihan"
                        :disabled="bulkProcessing"
                        @click="clearSelection"
                        ><X
                    /></Button>
                </div>
            </div>
        </Transition>
    </main>
</template>
