<script setup lang="ts">
import {
    ArrowRight,
    Pause,
    Percent,
    RotateCcw,
    Search,
    Trash2,
} from '@lucide/vue';
import { onClickOutside } from '@vueuse/core';
import { useTemplateRef } from 'vue';
import PosDiscountPanel from '@/components/pos/PosDiscountPanel.vue';
import { Button } from '@/components/ui/button';
import {
    type CartItem,
    type DiscountMode,
    type DiscountPanel,
} from '@/lib/pos';
import { cn } from '@/lib/utils';

defineProps<{
    cart: CartItem[];
    discountPanel: DiscountPanel;
    selectedItem: CartItem | null;
    selectedItemId: number | null;
    selectedItemIndex: number;
    receiptDiscountAmount: number;
    receiptDiscountBase: number;
    errors: Record<string, string>;
    actionProcessing: boolean;
}>();

const emit = defineEmits<{
    search: [];
    'toggle-discount': [panel: Exclude<DiscountPanel, null>];
    'close-discount': [];
    'select-item': [productUnitId: number];
    'clear-item': [item: CartItem];
    'clear-receipt': [];
    hold: [];
    recall: [];
    clear: [];
    pay: [];
}>();

const receiptDiscountMode = defineModel<DiscountMode>('receiptDiscountMode', {
    required: true,
});
const receiptDiscountValue = defineModel<number>('receiptDiscountValue', {
    required: true,
});
const receiptDiscountReason = defineModel<string>('receiptDiscountReason', {
    required: true,
});

const actionDock = useTemplateRef<HTMLElement>('actionDock');

onClickOutside(actionDock, () => emit('close-discount'));

const dockButtonClass =
    'h-10 shrink-0 gap-2 rounded-lg px-3 text-xs font-medium sm:px-3.5';
</script>

<template>
    <div
        ref="actionDock"
        class="pointer-events-none absolute inset-x-0 bottom-5 z-20 flex justify-center px-3 sm:bottom-6 sm:px-5"
    >
        <div class="pointer-events-auto relative max-w-full">
            <Transition
                enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
                enter-from-class="translate-y-2 scale-[0.98] opacity-0"
                leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                leave-to-class="translate-y-2 scale-[0.98] opacity-0"
            >
                <PosDiscountPanel
                    v-if="discountPanel"
                    :panel="discountPanel"
                    :cart="cart"
                    :selected-item="selectedItem"
                    :selected-item-id="selectedItemId"
                    :selected-item-index="selectedItemIndex"
                    :receipt-discount-amount="receiptDiscountAmount"
                    :receipt-discount-base="receiptDiscountBase"
                    v-model:receipt-discount-mode="receiptDiscountMode"
                    v-model:receipt-discount-value="receiptDiscountValue"
                    v-model:receipt-discount-reason="receiptDiscountReason"
                    :errors="errors"
                    @close="emit('close-discount')"
                    @select-item="emit('select-item', $event)"
                    @clear-item="emit('clear-item', $event)"
                    @clear-receipt="emit('clear-receipt')"
                />
            </Transition>

            <nav
                class="app-card flex max-w-[calc(100vw-1.5rem)] items-center gap-1 overflow-x-auto p-1.5"
                aria-label="Aksi transaksi"
            >
                <Button
                    type="button"
                    variant="ghost"
                    :class="dockButtonClass"
                    @click="emit('search')"
                >
                    <Search class="size-4" />
                    <span>Cari produk</span>
                    <kbd
                        class="bg-muted text-muted-foreground hidden rounded border px-1.5 py-0.5 text-[10px] font-medium md:inline-flex"
                        >F6</kbd
                    >
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    :class="dockButtonClass"
                    :disabled="!cart.length || actionProcessing"
                    @click="emit('hold')"
                >
                    <Pause class="size-4" />
                    <span>Hold</span>
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    :class="dockButtonClass"
                    :disabled="Boolean(cart.length) || actionProcessing"
                    @click="emit('recall')"
                >
                    <RotateCcw class="size-4" />
                    <span>Recall</span>
                </Button>
                <span class="bg-border mx-0.5 h-6 w-px shrink-0" />
                <Button
                    type="button"
                    variant="ghost"
                    :class="
                        cn(dockButtonClass, {
                            'bg-accent text-primary ring-primary/20 hover:bg-accent ring-1':
                                discountPanel === 'item',
                        })
                    "
                    :disabled="!cart.length"
                    :aria-expanded="discountPanel === 'item'"
                    @click="emit('toggle-discount', 'item')"
                >
                    <Percent class="size-4" />
                    <span>Diskon item</span>
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    :class="
                        cn(dockButtonClass, {
                            'bg-accent text-primary ring-primary/20 hover:bg-accent ring-1':
                                discountPanel === 'receipt',
                        })
                    "
                    :disabled="!cart.length"
                    :aria-expanded="discountPanel === 'receipt'"
                    @click="emit('toggle-discount', 'receipt')"
                >
                    <Percent class="size-4" />
                    <span>Diskon struk</span>
                    <kbd
                        class="bg-muted text-muted-foreground hidden rounded border px-1.5 py-0.5 text-[10px] font-medium md:inline-flex"
                        >F7</kbd
                    >
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :class="
                        cn(
                            dockButtonClass,
                            'border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive',
                        )
                    "
                    :disabled="!cart.length"
                    @click="emit('clear')"
                >
                    <Trash2 class="size-4" />
                    <span>Kosongkan</span>
                </Button>
                <span class="bg-border mx-0.5 h-6 w-px shrink-0" />
                <Button
                    type="button"
                    :class="cn(dockButtonClass, 'shadow-sm')"
                    :disabled="!cart.length"
                    @click="emit('pay')"
                >
                    <span>Pembayaran</span>
                    <ArrowRight class="size-4" />
                </Button>
            </nav>
        </div>
    </div>
</template>
