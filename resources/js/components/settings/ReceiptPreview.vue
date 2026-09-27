<script setup lang="ts">
import { computed } from 'vue';
import { padColumns } from '@/lib/printer/escpos';
import {
    wrapMultilinePrinterText,
    type ReceiptStoreIdentity,
} from '@/lib/printer/receipt';
import {
    PAPER_WIDTH_OPTIONS,
    printerChars,
    type PaperWidth,
} from '@/lib/printer/paper';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    store: ReceiptStoreIdentity;
    paperWidth: PaperWidth;
}>();

const emit = defineEmits<{
    'update:paperWidth': [value: PaperWidth];
}>();

type PreviewLine = {
    text: string;
    align: 'left' | 'center';
    emphasis?: boolean;
};

const width = computed(() => printerChars(props.paperWidth));

const lines = computed((): PreviewLine[] => {
    const chars = width.value;
    const result: PreviewLine[] = [];
    const pushCenter = (value: string, emphasis = false) => {
        for (const text of wrapMultilinePrinterText(value, chars)) {
            result.push({ text, align: 'center', emphasis });
        }
    };
    const pushLeft = (value: string) => {
        result.push({ text: value.slice(0, chars), align: 'left' });
    };
    const pushColumns = (left: string, right: string) => {
        pushLeft(padColumns(left, right, chars));
    };

    pushCenter(props.store.name || 'Nama bisnis', true);
    if (props.store.address?.trim()) {
        pushCenter(props.store.address);
    }
    if (props.store.phone?.trim()) {
        pushCenter(props.store.phone);
    }
    pushCenter('Mesin 1');
    pushLeft('-'.repeat(chars));
    pushColumns('Invoice', 'INV-CONTOH');
    pushColumns('Waktu', '22 Sep 2026 19:30');
    pushColumns('Kasir', 'Kasir');
    pushLeft('-'.repeat(chars));
    pushLeft('Contoh Produk');
    pushColumns('1 pcs x 10.000', '10.000');
    pushLeft('-'.repeat(chars));
    pushColumns('Subtotal', '10.000');
    pushColumns('Diskon', '0');
    pushLeft('='.repeat(chars));
    pushLeft(padColumns('Total', '10.000', chars));
    pushColumns('Tunai', '10.000');
    pushColumns('Kembalian', '0');
    result.push({ text: '', align: 'center' });
    pushCenter(
        props.store.receiptFooter?.trim() ||
            'Terima kasih sudah berbelanja.',
    );

    return result;
});

function selectWidth(value: string): void {
    const mm = Number(value);
    if (mm === 58 || mm === 60 || mm === 80) {
        emit('update:paperWidth', mm);
    }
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
                :variant="String(paperWidth) === option.value ? 'default' : 'outline'"
                @click="selectWidth(option.value)"
            >
                {{ option.label }}
            </Button>
        </div>
        <div
            class="overflow-x-auto rounded-xl border bg-slate-200/70 p-4 dark:bg-slate-800/40"
        >
            <div
                class="mx-auto rounded-sm bg-white px-3 py-4 text-slate-950 shadow-sm"
                :style="{ width: `${Math.max(width * 7.2, 220)}px` }"
            >
                <pre
                    class="font-mono text-[11px] leading-4 whitespace-pre"
                    >{{
                        lines
                            .map((line) => {
                                if (line.align === 'center' && line.text) {
                                    const pad = Math.max(
                                        0,
                                        Math.floor((width - line.text.length) / 2),
                                    );
                                    return ' '.repeat(pad) + line.text;
                                }
                                return line.text;
                            })
                            .join('\n')
                    }}</pre
                >
            </div>
        </div>
        <p class="text-muted-foreground text-xs leading-5">
            Pratinjau mengikuti lebar karakter printer thermal. Transaksi contoh
            hanya untuk melihat tata letak.
        </p>
    </div>
</template>
