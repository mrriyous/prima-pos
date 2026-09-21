<script setup lang="ts">
import { Barcode, LoaderCircle, PackageSearch } from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import { useTemplateRef } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Product } from '@/lib/pos';

defineProps<{
    loading: boolean;
    results: Product[];
}>();

const emit = defineEmits<{
    select: [product: Product];
    dismiss: [];
}>();

const search = defineModel<string>({ default: '' });
const searchBox = useTemplateRef<HTMLElement>('searchBox');
const searchInput = useTemplateRef('searchInput');

onClickOutside(searchBox, () => {
    if (search.value) emit('dismiss');
});

function focus(): void {
    searchInput.value?.$el?.focus();
}

function containsTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) return false;
    const input = searchInput.value?.$el;
    return (
        input instanceof HTMLElement &&
        (input === target || input.contains(target))
    );
}

defineExpose({ focus, containsTarget });
</script>

<template>
    <div ref="searchBox" class="relative mt-3">
        <Barcode
            class="text-primary pointer-events-none absolute top-1/2 left-4 z-10 size-5 -translate-y-1/2"
        />
        <Input
            ref="searchInput"
            v-model="search"
            class="border-primary/60 h-11 border-2 pr-11 pl-12"
            placeholder="Scan barcode atau ketik nama/SKU"
            autocomplete="off"
            autofocus
        />
        <LoaderCircle
            v-if="loading"
            class="text-primary pointer-events-none absolute top-1/2 right-4 size-5 -translate-y-1/2 animate-spin"
            aria-label="Mencari produk"
        />
        <div
            v-if="search"
            class="bg-popover absolute z-30 mt-1 max-h-80 w-full overflow-y-auto rounded-xl border p-1.5 shadow-xl"
        >
            <div
                v-if="loading"
                class="text-muted-foreground flex items-center justify-center gap-2 px-4 py-6 text-sm"
            >
                <LoaderCircle class="size-5 animate-spin" />
                Mencari produk…
            </div>
            <Button
                v-if="!loading"
                v-for="product in results"
                :key="product.product_unit_id"
                type="button"
                variant="ghost"
                class="h-auto w-full justify-start gap-4 rounded-lg px-3 py-2.5 text-left whitespace-normal disabled:opacity-50"
                :disabled="product.stock_quantity < 1"
                @click="emit('select', product)"
            >
                <span
                    class="bg-accent text-primary grid size-9 shrink-0 place-items-center rounded-lg"
                >
                    <Barcode class="size-4" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold">{{
                        product.name
                    }}</span>
                    <span class="text-muted-foreground block truncate text-xs">
                        {{ product.barcode || product.sku }} ·
                        {{ product.category_name || 'Tanpa kategori' }}
                    </span>
                </span>
                <span class="shrink-0 text-right">
                    <span class="block text-sm font-semibold">{{
                        product.price_formatted
                    }}</span>
                    <span
                        class="text-xs"
                        :class="
                            product.is_low_stock
                                ? 'text-amber-600'
                                : 'text-muted-foreground'
                        "
                        >{{ product.stock_label }}</span
                    >
                </span>
            </Button>
            <div
                v-if="!loading && !results.length"
                class="text-muted-foreground px-4 py-6 text-center text-sm"
            >
                <PackageSearch class="mx-auto mb-2 size-6" />
                Produk tidak ditemukan
            </div>
        </div>
    </div>
</template>
