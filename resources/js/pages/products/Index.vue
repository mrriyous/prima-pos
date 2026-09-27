<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Boxes,
    Tags,
    ChevronLeft,
    ChevronRight,
    Pencil,
    Plus,
    Search,
    Trash2,
} from '@lucide/vue';
import { computed, reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Product = {
    id: number;
    name: string;
    sku: string;
    barcode_display: string;
    category_display: string;
    category_code: string | null;
    sale_unit: string | null;
    sale_price_formatted: string;
    minimum_stock: number;
    is_active: boolean;
    status_label: string;
    stock: number;
    cost_price_formatted: string;
    average_cost_formatted: string;
    stock_value_formatted: string;
};
type Category = { id: number; name: string; code: string; option_label: string };
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    products: {
        data: Product[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string; category?: string };
    categories: Category[];
}>();
const filters = reactive({
    search: props.filters.search ?? '',
    category: props.filters.category ?? 'all',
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
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function resetFilters(): void {
    filters.search = '';
    filters.category = 'all';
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
</script>
<template>
    <Head title="Produk" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Produk</h1>
                <p class="text-muted-foreground mt-2">
                    Kelola satuan, barcode, harga jual, stok, dan harga modal.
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

        <section class="app-card p-5">
            <form
                class="grid gap-4 md:grid-cols-[minmax(220px,1fr)_220px_auto] md:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="product-search">Cari</Label>
                    <div class="relative">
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
                </div>
                <div class="app-form-field">
                    <Label for="category-filter">Kategori</Label>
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
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Daftar produk</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    {{ products.total }} produk
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Produk</th>
                            <th class="px-5 py-3 text-left">Kategori</th>
                            <th class="px-5 py-3 text-left">Barcode</th>
                            <th class="px-5 py-3 text-right">Stok dasar</th>
                            <th class="px-5 py-3 text-right">Harga rata-rata</th>
                            <th class="px-5 py-3 text-right">Nilai stok</th>
                            <th class="w-24 px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="product in products.data"
                            :key="product.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <p class="font-semibold">{{ product.name }}</p>
                                <span
                                    v-if="!product.is_active"
                                    class="mt-1 inline-flex rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600"
                                    >{{ product.status_label }}</span
                                >
                                <p class="text-muted-foreground text-xs">
                                    {{ product.sku }}
                                    <template v-if="product.sale_unit">
                                        · {{ product.sale_unit }}
                                        {{ product.sale_price_formatted }}
                                    </template>
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <p
                                    v-if="product.category_code"
                                    class="font-medium"
                                >
                                    {{ product.category_code }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ product.category_display }}
                                </p>
                            </td>
                            <td class="px-5 py-4 font-medium">
                                {{ product.barcode_display }}
                            </td>
                            <td class="px-5 py-4 text-right">
                                {{ product.stock }}
                            </td>
                            <td class="px-5 py-4 text-right">
                                <p>{{ product.average_cost_formatted }}</p>
                                <p class="text-muted-foreground text-xs">
                                    Harga modal {{ product.cost_price_formatted }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right font-semibold">
                                {{ product.stock_value_formatted }}
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-1">
                                    <Button as-child variant="ghost" size="icon"
                                        ><Link
                                            :href="`/products/${product.id}/edit`"
                                            :aria-label="`Edit ${product.name}`"
                                            ><Pencil class="size-4" /></Link
                                    ></Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="text-destructive"
                                        :aria-label="`Hapus ${product.name}`"
                                        @click="deleteProduct(product)"
                                        ><Trash2 class="size-4"
                                    /></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!products.data.length">
                            <td
                                colspan="7"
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
                v-if="products.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ products.from }}–{{ products.to }} dari
                    {{ products.total }}
                </p>
                <div class="flex gap-1">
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
    </main>
</template>
