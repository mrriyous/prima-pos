<script setup lang="ts">
import { computed } from 'vue';
import ReceiptPaper from '@/components/receipt/ReceiptPaper.vue';
import { Button } from '@/components/ui/button';
import {
    PAPER_WIDTH_OPTIONS,
    parsePaperWidth,
    printerChars,
    type PaperWidth,
} from '@/lib/printer/paper';
import { saleReceiptLines } from '@/lib/printer/receipt';
import type { ReceiptLayout, ReceiptSale } from '@/lib/printer/types';

const props = defineProps<{
    layout: ReceiptLayout;
    paperWidth: PaperWidth;
}>();

const emit = defineEmits<{
    'update:paperWidth': [value: PaperWidth];
}>();

const SAMPLE_SALE: ReceiptSale = {
    invoice_number: 'INV-CONTOH',
    completed_date: '22/09/26',
    completed_time: '19:30',
    cashier: 'Kasir',
    payment_method_label: 'Tunai',
    payment_reference: null,
    subtotal_formatted: 'Rp 29.000',
    receipt_discount: 2900,
    receipt_discount_formatted: 'Rp 2.900',
    receipt_discount_percentage_label: '10%',
    total_formatted: 'Rp 26.100',
    amount_paid_formatted: 'Rp 30.000',
    change_amount_formatted: 'Rp 3.900',
    items: [
        {
            name: 'Contoh Produk dengan Nama Panjang 500 ml',
            unit_price_formatted: 'Rp 10.000',
            quantity: 2,
            unit: 'pcs',
            subtotal_formatted: 'Rp 20.000',
            discount: 1000,
            discount_formatted: 'Rp 1.000',
            discount_percentage_label: '5%',
        },
        {
            name: 'Produk Tanpa Diskon',
            unit_price_formatted: 'Rp 10.000',
            quantity: 1,
            unit: 'pcs',
            subtotal_formatted: 'Rp 10.000',
            discount: 0,
            discount_formatted: 'Rp 0',
            discount_percentage_label: null,
        },
    ],
};

const lines = computed(() =>
    saleReceiptLines(SAMPLE_SALE, props.layout, props.paperWidth),
);

function selectWidth(value: string): void {
    const width = parsePaperWidth(value);
    if (width !== null) emit('update:paperWidth', width);
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-wrap gap-2">
            <Button
                v-for="option in PAPER_WIDTH_OPTIONS"
                :key="option.value"
                type="button"
                size="sm"
                :variant="
                    String(paperWidth) === option.value ? 'default' : 'outline'
                "
                @click="selectWidth(option.value)"
            >
                {{ option.label }}
            </Button>
        </div>
        <div class="overflow-x-auto rounded-xl border bg-slate-200/70 p-4">
            <ReceiptPaper :lines="lines" :chars="printerChars(paperWidth)" />
        </div>
        <p class="text-muted-foreground text-xs leading-5">
            Pratinjau mengikuti lebar karakter printer thermal. Transaksi contoh
            hanya untuk melihat tata letak.
        </p>
    </div>
</template>
