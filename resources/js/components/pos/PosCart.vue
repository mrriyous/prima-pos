<script setup lang="ts">
import { Minus, Plus, ShoppingCart, Tag, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { formatPercentage, formatRupiah } from '@/lib/money';
import {
    itemDiscountAmount,
    itemGrossSubtotal,
    itemNetSubtotal,
    type CartItem,
} from '@/lib/pos';

defineProps<{
    items: CartItem[];
}>();

const emit = defineEmits<{
    'update-quantity': [item: CartItem, changeBy: number];
    remove: [productUnitId: number];
}>();
</script>

<template>
    <div class="min-h-0 flex-1 overflow-auto pb-28">
        <div v-if="items.length" class="min-w-[720px]">
            <div
                class="text-muted-foreground bg-muted/50 sticky top-0 z-10 grid grid-cols-[minmax(280px,1fr)_120px_116px_140px_44px] items-center gap-3 border-b px-4 py-2 text-xs font-semibold sm:px-5"
            >
                <span>Produk</span>
                <span class="text-right">Harga</span>
                <span class="text-center">Jumlah</span>
                <span class="text-right">Subtotal</span>
                <span />
            </div>
            <article
                v-for="item in items"
                :key="item.product_unit_id"
                class="hover:bg-muted/20 grid grid-cols-[minmax(280px,1fr)_120px_116px_140px_44px] items-center gap-3 border-b px-4 py-3.5 sm:px-5"
            >
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold tracking-tight">
                        {{ item.name }}
                    </p>
                    <div class="mt-1 flex min-w-0 items-center gap-2">
                        <span
                            class="text-muted-foreground min-w-0 truncate text-xs tabular-nums"
                        >
                            {{ item.barcode || item.sku }}
                        </span>
                        <Badge
                            variant="secondary"
                            class="bg-muted text-foreground rounded-md border-transparent px-2 py-0.5 text-[11px] font-semibold"
                        >
                            {{ item.unit_abbreviation }}
                        </Badge>
                    </div>
                    <div
                        v-if="itemDiscountAmount(item) > 0"
                        class="text-destructive mt-2 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-xs font-semibold"
                    >
                        <Tag class="size-3.5 shrink-0" />
                        <span>
                            Diskon
                            <template v-if="item.discountMode === 'percent'">
                                {{ formatPercentage(item.discountValue) }}%
                            </template>
                        </span>
                        <span aria-hidden="true">−</span>
                        <span class="tabular-nums">
                            {{ formatRupiah(itemDiscountAmount(item)) }}
                        </span>
                        <span
                            v-if="item.discountReason"
                            class="text-muted-foreground min-w-0 truncate font-normal"
                        >
                            · {{ item.discountReason }}
                        </span>
                    </div>
                </div>
                <p class="text-right text-sm tabular-nums">
                    {{ item.price_formatted }}
                </p>
                <div
                    class="mx-auto flex h-8 items-center overflow-hidden rounded-lg border"
                >
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        class="rounded-none"
                        aria-label="Kurangi jumlah"
                        @click="emit('update-quantity', item, -1)"
                    >
                        <Minus class="size-3.5" />
                    </Button>
                    <span
                        class="w-10 border-x text-center text-sm leading-8 font-semibold"
                        >{{ item.quantity }}</span
                    >
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        class="rounded-none"
                        aria-label="Tambah jumlah"
                        @click="emit('update-quantity', item, 1)"
                    >
                        <Plus class="size-3.5" />
                    </Button>
                </div>
                <div class="text-right">
                    <p class="text-sm font-semibold tabular-nums">
                        {{ formatRupiah(itemNetSubtotal(item)) }}
                    </p>
                    <p
                        v-if="itemDiscountAmount(item) > 0"
                        class="text-muted-foreground text-[11px] tabular-nums line-through"
                    >
                        {{ formatRupiah(itemGrossSubtotal(item)) }}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="icon-sm"
                    class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                    title="Hapus produk"
                    @click="emit('remove', item.product_unit_id)"
                >
                    <Trash2 class="size-4" />
                </Button>
            </article>
        </div>
        <div
            v-else
            class="flex h-full min-h-72 flex-col items-center justify-center px-6 text-center"
        >
            <span
                class="bg-accent text-primary grid size-14 place-items-center rounded-xl"
            >
                <ShoppingCart class="size-6" />
            </span>
            <p class="mt-4 font-semibold">Belum ada produk</p>
            <p class="text-muted-foreground mt-1 max-w-sm text-sm leading-6">
                Scan barcode untuk menambahkan produk ke keranjang.
            </p>
        </div>
    </div>
</template>
