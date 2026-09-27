<script setup lang="ts">
import type { ReceiptPrintLine } from '@/lib/printer/receipt';

defineProps<{
    lines: ReceiptPrintLine[];
    chars: number;
}>();
</script>

<template>
    <div
        data-receipt-paper
        class="mx-auto w-fit rounded-sm bg-white px-3 py-4 text-slate-950 shadow-sm"
        :style="{ '--receipt-chars': chars }"
    >
        <div
            class="font-mono text-[11px] leading-4"
            :style="{ width: `${chars}ch` }"
        >
            <p
                v-for="(line, index) in lines"
                :key="index"
                class="min-h-4 whitespace-pre"
                :class="[
                    line.center && 'text-center',
                    line.bold && 'font-bold',
                ]"
                v-text="line.text"
            />
        </div>
    </div>
</template>
