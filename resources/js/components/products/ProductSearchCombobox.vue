<script setup lang="ts">
import { LoaderCircle, Package, PackageSearch, Search, X } from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import axios from 'axios';
import { computed, ref, useTemplateRef, watch } from 'vue';
import { Input } from '@/components/ui/input';
import {
    searchInventoryProducts,
    type InventoryProductOption,
    type InventoryProductParams,
} from '@/services/api/inventory';

const props = withDefaults(
    defineProps<{
        id?: string;
        placeholder?: string;
        disabled?: boolean;
        autofocus?: boolean;
        searchUrl?: string;
        searchParams?: InventoryProductParams;
    }>(),
    {
        placeholder: 'Cari nama, SKU, atau barcode',
        disabled: false,
        autofocus: false,
        searchUrl: '/inventory/products',
        searchParams: () => ({}),
    },
);

const selected = defineModel<InventoryProductOption | null>('modelValue', {
    default: null,
});

const searchBox = useTemplateRef<HTMLElement>('searchBox');
const searchInput = useTemplateRef('searchInput');
const search = ref('');
const results = ref<InventoryProductOption[]>([]);
const loading = ref(false);
const failed = ref(false);
const open = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let abortController: AbortController | null = null;

const formatStock = (product: InventoryProductOption): string =>
    `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(product.stock)} ${product.unit}`;

const showPanel = computed(
    () => open.value && !selected.value && search.value.trim().length > 0,
);

watch(search, (value) => {
    if (searchTimer) clearTimeout(searchTimer);
    failed.value = false;
    if (!value.trim() || selected.value) {
        abortController?.abort();
        results.value = [];
        loading.value = false;
        return;
    }
    loading.value = true;
    open.value = true;
    searchTimer = setTimeout(() => {
        void runSearch(value);
    }, 300);
});

async function runSearch(rawQuery: string): Promise<void> {
    const query = rawQuery.trim();
    if (!query) {
        results.value = [];
        loading.value = false;
        return;
    }
    abortController?.abort();
    abortController = new AbortController();
    loading.value = true;
    failed.value = false;
    try {
        const data = await searchInventoryProducts(
            query,
            abortController.signal,
            props.searchUrl,
            props.searchParams,
        );
        if (search.value.trim() === query) {
            results.value = data;
        }
    } catch (error) {
        if (
            axios.isCancel(error) ||
            (axios.isAxiosError(error) && error.code === 'ERR_CANCELED')
        ) {
            return;
        }
        failed.value = true;
        results.value = [];
    } finally {
        loading.value = false;
    }
}

function selectProduct(product: InventoryProductOption): void {
    selected.value = product;
    search.value = '';
    results.value = [];
    open.value = false;
    loading.value = false;
}

function clearProduct(): void {
    selected.value = null;
    search.value = '';
    results.value = [];
    failed.value = false;
    void focusInput();
}

function dismiss(): void {
    open.value = false;
}

async function onEnter(): Promise<void> {
    if (selected.value) return;
    if (searchTimer) clearTimeout(searchTimer);
    await runSearch(search.value);
    if (results.value[0]) {
        selectProduct(results.value[0]);
    }
}

function onEscape(): void {
    if (showPanel.value) {
        dismiss();
        return;
    }
    if (search.value) {
        search.value = '';
    }
}

async function focusInput(): Promise<void> {
    await Promise.resolve();
    searchInput.value?.$el?.focus();
}

onClickOutside(searchBox, () => {
    if (showPanel.value) dismiss();
});

defineExpose({ focus: focusInput, clear: clearProduct });
</script>

<template>
    <div ref="searchBox" class="relative">
        <div
            v-if="selected"
            class="border-input flex items-center gap-3 rounded-lg border bg-white px-3 py-2 shadow-xs"
        >
            <span
                class="bg-accent text-primary grid size-9 shrink-0 place-items-center overflow-hidden rounded-lg border"
            >
                <img
                    v-if="selected.image_url"
                    :src="selected.image_url"
                    :alt="selected.name"
                    class="size-full object-cover"
                />
                <Package v-else class="size-4" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold">{{
                    selected.name
                }}</span>
                <span class="text-muted-foreground block truncate text-xs">
                    {{ selected.sku }} · stok {{ formatStock(selected) }}
                </span>
            </span>
            <button
                type="button"
                class="text-muted-foreground hover:bg-accent hover:text-foreground rounded-md p-1.5"
                :disabled="disabled"
                aria-label="Ganti produk"
                @click="clearProduct"
            >
                <X class="size-4" />
            </button>
        </div>
        <template v-else>
            <Search
                class="text-primary pointer-events-none absolute top-1/2 left-4 z-10 size-4 -translate-y-1/2"
            />
            <Input
                :id="id"
                ref="searchInput"
                v-model="search"
                class="border-primary/60 pr-11 pl-11"
                :placeholder="placeholder"
                autocomplete="off"
                :disabled="disabled"
                :autofocus="autofocus"
                @focus="open = search.trim().length > 0"
                @keydown.enter.prevent="onEnter"
                @keydown.escape.prevent="onEscape"
            />
            <LoaderCircle
                v-if="loading"
                class="text-primary pointer-events-none absolute top-1/2 right-4 size-4 -translate-y-1/2 animate-spin"
                aria-label="Mencari produk"
            />
            <div
                v-if="showPanel"
                class="bg-popover absolute z-30 mt-1 max-h-80 w-full overflow-y-auto rounded-xl border p-1.5 shadow-xl"
            >
                <div
                    v-if="loading"
                    class="text-muted-foreground flex items-center justify-center gap-2 px-4 py-6 text-sm"
                >
                    <LoaderCircle class="size-5 animate-spin" />
                    Mencari produk…
                </div>
                <div
                    v-else-if="failed"
                    class="text-muted-foreground px-4 py-6 text-center text-sm"
                >
                    Gagal mencari produk. Coba lagi.
                </div>
                <template v-else-if="results.length">
                    <button
                        v-for="product in results"
                        :key="product.id"
                        type="button"
                        class="hover:bg-accent flex w-full items-center gap-4 rounded-lg px-3 py-2.5 text-left"
                        @click="selectProduct(product)"
                    >
                        <span
                            class="bg-accent text-primary grid size-9 shrink-0 place-items-center overflow-hidden rounded-lg border"
                        >
                            <img
                                v-if="product.image_url"
                                :src="product.image_url"
                                :alt="product.name"
                                class="size-full object-cover"
                            />
                            <Package v-else class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate text-sm font-semibold"
                                >{{ product.name }}</span
                            >
                            <span
                                class="text-muted-foreground block truncate text-xs"
                                >{{ product.sku }}</span
                            >
                        </span>
                        <span class="shrink-0 text-right">
                            <span
                                class="block text-sm font-semibold"
                                :class="
                                    product.is_low_stock
                                        ? 'text-amber-600'
                                        : 'text-foreground'
                                "
                                >{{ formatStock(product) }}</span
                            >
                            <span class="text-muted-foreground text-xs"
                                >stok</span
                            >
                        </span>
                    </button>
                </template>
                <div
                    v-else
                    class="text-muted-foreground px-4 py-6 text-center text-sm"
                >
                    <PackageSearch class="mx-auto mb-2 size-6" />
                    Produk tidak ditemukan
                </div>
            </div>
        </template>
    </div>
</template>
