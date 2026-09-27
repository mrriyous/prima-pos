<script setup lang="ts">
import {
    Banknote,
    Coins,
    CreditCard,
    Landmark,
    Printer,
    QrCode,
    ShoppingCart,
} from '@lucide/vue';
import { computed, nextTick, useTemplateRef, watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatPercentage, formatRupiah } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { CheckoutPaymentMethod } from '@/services/api/pos';

const props = defineProps<{
    paymentMethods: CheckoutPaymentMethod[];
    itemCount: number;
    subtotal: number;
    itemDiscountTotal: number;
    receiptDiscountAmount: number;
    receiptDiscountPercentage: number | null;
    total: number;
    change: number;
    processing: boolean;
    checkoutBlocked: boolean;
    errors: Record<string, string>;
}>();

const emit = defineEmits<{
    checkout: [];
}>();

const paymentMethod = defineModel<string>('paymentMethod', {
    required: true,
});
const paymentFields = defineModel<Record<string, string>>('paymentFields', {
    required: true,
});
const amountReceived = defineModel<number | null>('amountReceived', {
    required: true,
});

const paymentPanel = useTemplateRef<HTMLElement>('paymentPanel');
const amountReceivedInput = useTemplateRef('amountReceivedInput');

const selectedMethod = computed(
    () =>
        props.paymentMethods.find(
            (method) => method.code === paymentMethod.value,
        ) ??
        props.paymentMethods[0] ??
        null,
);

const isCash = computed(
    () => selectedMethod.value?.affects_cash_drawer === true,
);

function methodIcon(code: string) {
    if (code === 'cash') return Banknote;
    if (code === 'qris') return QrCode;
    if (code === 'transfer') return Landmark;
    return CreditCard;
}

function selectMethod(code: string): void {
    paymentMethod.value = code;
}

watch(
    selectedMethod,
    (method) => {
        if (!method) {
            return;
        }
        const next: Record<string, string> = {};
        for (const field of method.fields) {
            next[field.key] = paymentFields.value[field.key] ?? '';
        }
        paymentFields.value = next;
    },
    { immediate: true },
);

function focusPayment(): void {
    paymentPanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    void nextTick(() => {
        if (isCash.value) {
            const target =
                amountReceivedInput.value?.$el?.querySelector('input');
            if (target instanceof HTMLElement) target.focus();
            return;
        }
        const firstField = paymentPanel.value?.querySelector<HTMLInputElement>(
            'input:not([type="hidden"])',
        );
        // Prefer the first dynamic payment field under the method buttons.
        const fieldInputs =
            paymentPanel.value?.querySelectorAll<HTMLInputElement>(
                '[id^="payment-field-"]',
            );
        const target = fieldInputs?.[0] ?? firstField;
        if (target instanceof HTMLElement) target.focus();
    });
}

defineExpose({ focusPayment });
</script>

<template>
    <aside class="flex flex-col gap-4 p-4 xl:h-full xl:overflow-y-auto">
        <section class="app-card">
            <div class="flex items-center justify-between gap-3 px-5 py-4">
                <div class="flex min-w-0 items-center gap-3">
                    <span
                        class="bg-accent text-primary grid size-9 shrink-0 place-items-center rounded-lg"
                    >
                        <ShoppingCart class="size-4" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-semibold">Ringkasan transaksi</h2>
                        <p class="text-muted-foreground text-xs">
                            {{ itemCount }} item
                        </p>
                    </div>
                </div>
            </div>
            <div class="space-y-3 px-5 pb-5 text-sm">
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Subtotal</span>
                    <span class="font-medium tabular-nums">{{
                        formatRupiah(subtotal)
                    }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted-foreground">Diskon item</span>
                    <span
                        class="font-medium tabular-nums"
                        :class="itemDiscountTotal > 0 ? 'text-destructive' : ''"
                    >
                        {{
                            itemDiscountTotal > 0
                                ? `-${formatRupiah(itemDiscountTotal)}`
                                : formatRupiah(0)
                        }}
                    </span>
                </div>
                <div class="flex justify-between">
                    <span
                        :class="
                            receiptDiscountAmount > 0
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        Diskon struk
                        <template v-if="receiptDiscountPercentage !== null">
                            {{ formatPercentage(receiptDiscountPercentage) }}%
                        </template>
                    </span>
                    <span
                        class="flex items-center gap-2 font-medium tabular-nums"
                        :class="
                            receiptDiscountAmount > 0 ? 'text-destructive' : ''
                        "
                    >
                        <span
                            v-if="receiptDiscountAmount > 0"
                            class="text-destructive/40"
                            aria-hidden="true"
                            >|</span
                        >
                        {{
                            receiptDiscountAmount > 0
                                ? `-${formatRupiah(receiptDiscountAmount)}`
                                : formatRupiah(0)
                        }}
                    </span>
                </div>
                <div
                    class="text-primary flex items-center justify-between rounded-xl bg-emerald-50 px-4 py-3"
                >
                    <span class="font-semibold">Total</span>
                    <span
                        class="text-2xl font-semibold tracking-tight tabular-nums"
                        >{{ formatRupiah(total) }}</span
                    >
                </div>
            </div>
        </section>

        <section ref="paymentPanel" class="app-card scroll-mt-4 p-5">
            <div class="flex items-center gap-3">
                <span
                    class="bg-accent text-primary grid size-9 shrink-0 place-items-center rounded-lg"
                >
                    <CreditCard class="size-4" />
                </span>
                <div>
                    <h2 class="font-semibold">Pembayaran</h2>
                    <p class="text-muted-foreground text-xs">
                        Pilih metode pembayaran
                    </p>
                </div>
            </div>
            <div
                class="mt-4 grid gap-2"
                :class="
                    paymentMethods.length > 3
                        ? 'grid-cols-2 sm:grid-cols-3'
                        : 'grid-cols-3'
                "
            >
                <Button
                    v-for="method in paymentMethods"
                    :key="method.code"
                    type="button"
                    variant="outline"
                    :class="
                        cn(
                            'h-20 w-full flex-col gap-1.5 rounded-xl px-2 text-xs font-medium motion-reduce:transition-none',
                            paymentMethod === method.code
                                ? 'border-primary text-primary hover:text-primary bg-emerald-50 shadow-xs hover:bg-emerald-50'
                                : 'text-muted-foreground hover:border-primary/40 hover:bg-accent/60 bg-white',
                        )
                    "
                    @click="selectMethod(method.code)"
                >
                    <component
                        :is="methodIcon(method.code)"
                        class="size-5 shrink-0"
                    />
                    <span class="line-clamp-2">{{ method.name }}</span>
                </Button>
            </div>

            <div v-if="isCash" class="app-form-field mt-5">
                <Label for="amount-received" required>Uang diterima</Label>
                <CurrencyInput
                    id="amount-received"
                    ref="amountReceivedInput"
                    v-model="amountReceived"
                    input-class="text-lg font-semibold tabular-nums"
                    placeholder="0"
                />
                <InputError :message="errors.amount_received" />
            </div>

            <div
                v-for="field in selectedMethod?.fields ?? []"
                :key="field.key"
                class="app-form-field mt-5"
            >
                <Label
                    :for="`payment-field-${field.key}`"
                    :required="field.required"
                >
                    {{ field.label }}
                </Label>
                <Input
                    :id="`payment-field-${field.key}`"
                    v-model="paymentFields[field.key]"
                    :placeholder="field.label"
                />
                <InputError
                    :message="
                        errors[`payment_fields.${field.key}`] ||
                        errors.payment_reference
                    "
                />
            </div>

            <div
                v-if="isCash"
                class="text-primary mt-4 flex items-center justify-between rounded-xl bg-emerald-50 px-4 py-3"
            >
                <span class="flex items-center gap-2 text-sm font-medium">
                    <Coins class="size-4" />
                    Kembalian
                </span>
                <span
                    class="text-xl font-semibold tracking-tight tabular-nums"
                    >{{ formatRupiah(change) }}</span
                >
            </div>
            <InputError :message="errors.items || errors.shift" />
            <Button
                size="xl"
                class="mt-5 w-full justify-between px-4 shadow-sm"
                :disabled="checkoutBlocked"
                @click="emit('checkout')"
            >
                <Printer class="size-5" />
                <span class="flex-1 text-center">{{
                    processing ? 'Memproses…' : 'Bayar & simpan'
                }}</span>
                <kbd
                    class="rounded-md border border-white/20 bg-white/15 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-white"
                    >F8</kbd
                >
            </Button>
        </section>
    </aside>
</template>
