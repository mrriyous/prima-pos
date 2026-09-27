<script setup lang="ts">
import { Check, X } from '@lucide/vue';
import { nextTick, useTemplateRef, watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRupiah } from '@/lib/money';
import {
    DISCOUNT_MODE_OPTIONS,
    itemDiscountAmount,
    itemGrossSubtotal,
    itemNetSubtotal,
    type CartItem,
    type DiscountMode,
} from '@/lib/pos';

const props = defineProps<{
    panel: 'item' | 'receipt';
    cart: CartItem[];
    selectedItem: CartItem | null;
    selectedItemId: number | null;
    selectedItemIndex: number;
    receiptDiscountAmount: number;
    receiptDiscountBase: number;
    errors: Record<string, string>;
}>();

const emit = defineEmits<{
    close: [];
    'select-item': [productUnitId: number];
    'clear-item': [item: CartItem];
    'clear-receipt': [];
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

const itemList = useTemplateRef<HTMLElement>('itemList');

watch(
    () => [props.panel, props.selectedItemId] as const,
    () => {
        void nextTick(() => {
            itemList.value
                ?.querySelector<HTMLElement>('[aria-current="true"]')
                ?.scrollIntoView({ block: 'nearest' });
        });
    },
    { immediate: true },
);
</script>

<template>
    <section
        aria-label="Atur diskon"
        class="app-card absolute right-0 bottom-[calc(100%+0.625rem)] w-[min(28rem,calc(100vw-1.5rem))] p-4 shadow-lg sm:right-auto sm:left-1/2 sm:-translate-x-1/2"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-sm font-semibold">
                    {{ panel === 'item' ? 'Diskon item' : 'Diskon struk' }}
                </h2>
                <p class="text-muted-foreground mt-0.5 text-xs">
                    {{
                        panel === 'item'
                            ? 'Pilih produk lalu tentukan potongannya.'
                            : 'Potongan diterapkan setelah seluruh diskon item.'
                    }}
                </p>
            </div>
            <Button
                variant="ghost"
                size="icon-sm"
                aria-label="Tutup pengaturan diskon"
                @click="emit('close')"
            >
                <X class="size-4" />
            </Button>
        </div>

        <div
            v-if="panel === 'item'"
            ref="itemList"
            class="bg-muted/40 mt-4 max-h-40 space-y-1 overflow-y-auto rounded-lg border p-1.5"
        >
            <Button
                v-for="item in cart"
                :key="item.product_unit_id"
                type="button"
                :variant="
                    selectedItemId === item.product_unit_id
                        ? 'outline'
                        : 'ghost'
                "
                size="sm"
                class="grid h-auto w-full grid-cols-[1.5rem_minmax(0,1fr)_auto] justify-start gap-2 rounded-md px-2.5 py-2.5 text-left text-xs whitespace-normal"
                :class="
                    selectedItemId === item.product_unit_id
                        ? 'border-primary bg-accent text-accent-foreground ring-primary/15 hover:bg-accent shadow-xs ring-2'
                        : 'text-muted-foreground hover:bg-background'
                "
                :aria-current="selectedItemId === item.product_unit_id"
                @click="emit('select-item', item.product_unit_id)"
            >
                <span
                    class="grid size-5 place-items-center rounded-full border"
                    :class="
                        selectedItemId === item.product_unit_id
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border bg-background'
                    "
                >
                    <Check
                        v-if="selectedItemId === item.product_unit_id"
                        class="size-3"
                    />
                </span>
                <span class="min-w-0 truncate font-semibold">{{
                    item.name
                }}</span>
                <span class="shrink-0 font-medium tabular-nums">{{
                    formatRupiah(itemGrossSubtotal(item))
                }}</span>
            </Button>
        </div>

        <template v-if="panel === 'item' && selectedItem">
            <div class="bg-muted mt-4 grid grid-cols-2 gap-1 rounded-lg p-1">
                <Button
                    v-for="option in DISCOUNT_MODE_OPTIONS"
                    :key="option[0]"
                    type="button"
                    :variant="
                        selectedItem.discountMode === option[0]
                            ? 'default'
                            : 'ghost'
                    "
                    size="sm"
                    class="rounded-lg px-3 py-2 text-xs font-medium"
                    :class="
                        selectedItem.discountMode !== option[0]
                            ? 'text-muted-foreground hover:text-foreground'
                            : ''
                    "
                    @click="selectedItem.discountMode = option[0]"
                >
                    {{ option[1] }}
                </Button>
            </div>
            <div class="app-form-field mt-4">
                <Label for="item-discount-value">Nilai diskon</Label>
                <CurrencyInput
                    v-if="selectedItem.discountMode === 'amount'"
                    id="item-discount-value"
                    v-model="selectedItem.discountValue"
                    placeholder="0"
                />
                <div v-else class="relative">
                    <Input
                        id="item-discount-value"
                        v-model.number="selectedItem.discountValue"
                        type="number"
                        min="0"
                        max="100"
                        class="pr-11"
                        placeholder="0"
                    />
                    <span
                        class="text-muted-foreground pointer-events-none absolute top-1/2 right-4 -translate-y-1/2 text-sm font-semibold"
                        >%</span
                    >
                </div>
                <p class="text-muted-foreground text-xs">
                    Potongan
                    {{ formatRupiah(itemDiscountAmount(selectedItem)) }}
                    · subtotal
                    {{ formatRupiah(itemNetSubtotal(selectedItem)) }}
                </p>
                <InputError
                    :message="errors[`items.${selectedItemIndex}.discount`]"
                />
            </div>
            <div
                v-if="itemDiscountAmount(selectedItem) > 0"
                class="app-form-field mt-4"
            >
                <Label for="item-discount-reason"
                    >Alasan diskon (opsional)</Label
                >
                <Input
                    id="item-discount-reason"
                    v-model="selectedItem.discountReason"
                    placeholder="Contoh: kemasan rusak ringan"
                />
                <InputError
                    :message="
                        errors[`items.${selectedItemIndex}.discount_reason`]
                    "
                />
            </div>
            <div
                class="mt-4 flex items-center justify-between gap-3 border-t pt-3"
            >
                <Button
                    v-if="itemDiscountAmount(selectedItem) > 0"
                    variant="outline"
                    size="sm"
                    class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                    @click="emit('clear-item', selectedItem)"
                >
                    Hapus diskon
                </Button>
                <span v-else />
                <Button
                    size="sm"
                    :disabled="
                        itemDiscountAmount(selectedItem) >
                        itemGrossSubtotal(selectedItem)
                    "
                    @click="emit('close')"
                >
                    Terapkan
                </Button>
            </div>
        </template>

        <template v-if="panel === 'receipt'">
            <div class="bg-muted mt-4 grid grid-cols-2 gap-1 rounded-lg p-1">
                <Button
                    v-for="option in DISCOUNT_MODE_OPTIONS"
                    :key="option[0]"
                    type="button"
                    :variant="
                        receiptDiscountMode === option[0] ? 'default' : 'ghost'
                    "
                    size="sm"
                    class="rounded-lg px-3 py-2 text-xs font-medium"
                    :class="
                        receiptDiscountMode !== option[0]
                            ? 'text-muted-foreground hover:text-foreground'
                            : ''
                    "
                    @click="receiptDiscountMode = option[0]"
                >
                    {{ option[1] }}
                </Button>
            </div>
            <div class="app-form-field mt-4">
                <Label for="receipt-discount-value">Nilai diskon</Label>
                <CurrencyInput
                    v-if="receiptDiscountMode === 'amount'"
                    id="receipt-discount-value"
                    v-model="receiptDiscountValue"
                    placeholder="0"
                    :aria-invalid="Boolean(errors.discount)"
                />
                <div v-else class="relative">
                    <Input
                        id="receipt-discount-value"
                        v-model.number="receiptDiscountValue"
                        type="number"
                        min="0"
                        max="100"
                        class="pr-11"
                        placeholder="0"
                        :aria-invalid="Boolean(errors.discount)"
                    />
                    <span
                        class="text-muted-foreground pointer-events-none absolute top-1/2 right-4 -translate-y-1/2 text-sm font-semibold"
                        >%</span
                    >
                </div>
                <InputError :message="errors.discount" />
                <p class="text-muted-foreground text-xs">
                    Potongan {{ formatRupiah(receiptDiscountAmount) }} dari
                    {{ formatRupiah(receiptDiscountBase) }}
                </p>
            </div>
            <div v-if="receiptDiscountAmount > 0" class="app-form-field mt-4">
                <Label for="receipt-discount-reason"
                    >Alasan diskon (opsional)</Label
                >
                <Input
                    id="receipt-discount-reason"
                    v-model="receiptDiscountReason"
                    placeholder="Contoh: promo akhir pekan"
                    :aria-invalid="Boolean(errors.discount_reason)"
                />
                <InputError :message="errors.discount_reason" />
            </div>
            <div
                class="mt-4 flex items-center justify-between gap-3 border-t pt-3"
            >
                <Button
                    v-if="receiptDiscountAmount > 0"
                    variant="outline"
                    size="sm"
                    class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                    @click="emit('clear-receipt')"
                >
                    Hapus diskon
                </Button>
                <span v-else />
                <Button
                    size="sm"
                    :disabled="receiptDiscountAmount > receiptDiscountBase"
                    @click="emit('close')"
                >
                    Terapkan
                </Button>
            </div>
        </template>
    </section>
</template>
