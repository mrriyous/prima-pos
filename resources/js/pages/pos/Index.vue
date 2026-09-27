<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import PosActionDock from '@/components/pos/PosActionDock.vue';
import PosCart from '@/components/pos/PosCart.vue';
import PosCheckout from '@/components/pos/PosCheckout.vue';
import PosProductAlert from '@/components/pos/PosProductAlert.vue';
import PosProductSearch from '@/components/pos/PosProductSearch.vue';
import PosRecallDialog from '@/components/modal/Pos/PosRecallDialog.vue';
import { Button } from '@/components/ui/button';
import { usePosTransaction } from '@/composables/usePosTransaction';
import type { Product } from '@/lib/pos';
import type { CheckoutPaymentMethod } from '@/services/api/pos';

const SCAN_GAP_MS = 80;
const MIN_SCAN_LENGTH = 4;

const props = defineProps<{
    products: Product[];
    next_invoice_number: string;
    payment_methods: CheckoutPaymentMethod[];
}>();

const searchInput = useTemplateRef<{
    focus: () => void;
    containsTarget: (target: EventTarget | null) => boolean;
}>('searchInput');
const checkoutPanel = useTemplateRef<{ focusPayment: () => void }>(
    'checkoutPanel',
);
let lastScanKeyAt = 0;

const pos = usePosTransaction(
    () => props.products,
    () => searchInput.value?.focus(),
    () => props.payment_methods,
);

function focusScanner(): void {
    pos.closeDiscountPanel();
    void nextTick(() => searchInput.value?.focus());
}

function focusPayment(): void {
    pos.closeDiscountPanel();
    checkoutPanel.value?.focusPayment();
}

function isEditableTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) return false;
    const tag = target.tagName;
    return (
        tag === 'INPUT' ||
        tag === 'TEXTAREA' ||
        tag === 'SELECT' ||
        target.isContentEditable
    );
}

function characterFromKey(event: KeyboardEvent): string | null {
    if (event.key.length === 1) return event.key;
    const numpad = /^Numpad([0-9])$/.exec(event.code);
    return numpad ? numpad[1] : null;
}

function handleKeyboard(event: KeyboardEvent): void {
    if (pos.recallDialogOpen) return;
    if (event.key === 'F6') {
        event.preventDefault();
        focusScanner();
        return;
    }
    if (event.key === 'F7' && pos.cart.length) {
        event.preventDefault();
        pos.openDiscountPanel('receipt');
        return;
    }
    if (event.key === 'F8') {
        event.preventDefault();
        if (pos.cart.length && !pos.processing) void pos.submitCheckout();
        return;
    }
    if (event.isComposing || event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }

    const now = Date.now();
    const isTerminator = event.key === 'Enter' || event.key === 'Tab';
    if (isTerminator) {
        const buffered = pos.scannerBuffer.trim();
        pos.scannerBuffer = '';
        const inSearch =
            searchInput.value?.containsTarget(event.target) ?? false;
        if (isEditableTarget(event.target) && !inSearch) return;
        const query = (inSearch ? pos.search.trim() : '') || buffered;
        if (!query) return;
        if (buffered.length >= MIN_SCAN_LENGTH || inSearch) {
            event.preventDefault();
            pos.commitSearch(query);
        }
        return;
    }

    if (event.key === 'Escape') {
        if (pos.discountPanel) {
            pos.closeDiscountPanel();
            void nextTick(() => searchInput.value?.focus());
            return;
        }
        pos.scannerBuffer = '';
        pos.dismissSearch();
        return;
    }

    if (event.key === 'Backspace') {
        if (now - lastScanKeyAt <= SCAN_GAP_MS) {
            pos.scannerBuffer = pos.scannerBuffer.slice(0, -1);
        }
        return;
    }

    const character = characterFromKey(event);
    if (character === null) return;
    if (now - lastScanKeyAt > SCAN_GAP_MS) pos.scannerBuffer = '';
    lastScanKeyAt = now;
    pos.scannerBuffer += character;
    if (event.key.length !== 1 && /^Numpad[0-9]$/.test(event.code)) {
        event.preventDefault();
        if (searchInput.value?.containsTarget(event.target)) {
            pos.search += character;
        }
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeyboard, true);
    void nextTick(() => searchInput.value?.focus());
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyboard, true);
});

defineOptions({ layout: { breadcrumbs: [{ title: 'Kasir', href: '/pos' }] } });
</script>

<template>
    <Head title="Kasir" />
    <main class="min-w-0 flex-1 bg-white">
        <PosProductAlert :message="pos.productAlert" />
        <div
            class="grid min-h-[calc(100svh-4rem)] xl:h-[calc(100svh-4rem)] xl:grid-cols-[minmax(0,1fr)_26rem] xl:overflow-hidden"
        >
            <section class="relative flex min-h-0 min-w-0 flex-col border-r">
                <div class="shrink-0 border-b px-4 py-3 sm:px-5">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-baseline gap-3">
                            <h1 class="text-lg font-semibold tracking-tight">
                                Transaksi aktif
                            </h1>
                            <span class="text-muted-foreground text-sm"
                                >{{ pos.cart.length }} produk ·
                                {{ pos.itemCount }} item
                            </span>
                        </div>
                        <p
                            class="text-muted-foreground text-sm"
                            title="Nomor struk yang akan dicetak untuk transaksi ini"
                        >
                            No. struk
                            <span
                                class="text-foreground ml-1.5 font-semibold tracking-tight tabular-nums"
                                >{{ next_invoice_number }}</span
                            >
                        </p>
                    </div>

                    <div
                        v-if="!pos.activeShift"
                        class="mt-3 flex items-center justify-between gap-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm"
                    >
                        <div>
                            <span class="font-semibold text-amber-900"
                                >Shift belum dibuka.</span
                            >
                        </div>
                        <Button as-child size="sm"
                            ><a href="/store-operations">Buka Shift</a></Button
                        >
                    </div>

                    <PosProductSearch
                        ref="searchInput"
                        v-model="pos.search"
                        :loading="pos.searchLoading"
                        :results="pos.searchResults"
                        @select="pos.addProduct"
                        @dismiss="pos.dismissSearch"
                    />
                </div>

                <PosCart
                    :items="pos.cart"
                    @update-quantity="pos.updateQuantity"
                    @remove="pos.removeItem"
                />

                <PosActionDock
                    :cart="pos.cart"
                    :discount-panel="pos.discountPanel"
                    :selected-item="pos.selectedDiscountItem"
                    :selected-item-id="pos.selectedDiscountItemId"
                    :selected-item-index="pos.selectedDiscountItemIndex"
                    :receipt-discount-amount="pos.receiptDiscountAmount"
                    :receipt-discount-base="pos.receiptDiscountBase"
                    v-model:receipt-discount-mode="pos.receiptDiscountMode"
                    v-model:receipt-discount-value="pos.receiptDiscountValue"
                    v-model:receipt-discount-reason="pos.receiptDiscountReason"
                    :errors="pos.errors"
                    :action-processing="pos.heldActionProcessing"
                    @search="focusScanner"
                    @toggle-discount="pos.openDiscountPanel"
                    @close-discount="pos.closeDiscountPanel"
                    @select-item="pos.selectedDiscountItemId = $event"
                    @clear-item="pos.clearItemDiscount"
                    @clear-receipt="pos.clearReceiptDiscount"
                    @hold="pos.holdCurrentTransaction"
                    @recall="pos.openRecallDialog"
                    @clear="pos.clearCart"
                    @pay="focusPayment"
                />
            </section>

            <PosCheckout
                ref="checkoutPanel"
                :payment-methods="props.payment_methods"
                :item-count="pos.itemCount"
                :subtotal="pos.subtotal"
                :item-discount-total="pos.itemDiscountTotal"
                :receipt-discount-amount="pos.receiptDiscountAmount"
                :receipt-discount-percentage="pos.receiptDiscountPercentage"
                :total="pos.total"
                :change="pos.change"
                :processing="pos.processing"
                :checkout-blocked="pos.checkoutBlocked"
                :errors="pos.errors"
                v-model:payment-method="pos.paymentMethod"
                v-model:payment-fields="pos.paymentFields"
                v-model:amount-received="pos.amountReceived"
                @checkout="pos.submitCheckout"
            />
        </div>

        <PosRecallDialog
            v-model:open="pos.recallDialogOpen"
            :transactions="pos.heldTransactions"
            :loading="pos.heldTransactionsLoading"
            :recalling-id="pos.recallingHeldTransactionId"
            @recall="pos.recallTransaction"
        />
    </main>
</template>
