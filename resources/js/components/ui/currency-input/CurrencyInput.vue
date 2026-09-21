<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed, nextTick, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

export interface CurrencyConfig {
    code: string;
    symbol: string;
    decimals?: number;
    thousandsSeparator?: string;
    decimalSeparator?: string;
}

const props = withDefaults(
    defineProps<{
        modelValue?: number | string | null;
        currency?: CurrencyConfig;
        id?: string;
        placeholder?: string;
        class?: HTMLAttributes['class'];
        inputClass?: HTMLAttributes['class'];
        disabled?: boolean;
    }>(),
    {
        modelValue: null,
        currency: () => ({
            code: 'IDR',
            symbol: 'Rp',
            decimals: 0,
            thousandsSeparator: '.',
            decimalSeparator: ',',
        }),
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: number | null];
}>();

const displayValue = ref('');
const decimals = computed(() => props.currency.decimals ?? 0);
const thousandsSeparator = computed(
    () => props.currency.thousandsSeparator ?? '.',
);
const decimalSeparator = computed(() => props.currency.decimalSeparator ?? ',');

function escapeRegex(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function toNumber(value: number | string | null | undefined): number | null {
    if (value === null || value === undefined || value === '') return null;
    const number = typeof value === 'string' ? Number(value) : value;
    return Number.isFinite(number) ? number : null;
}

function formatToDisplay(value: number | null): string {
    if (value === null || Number.isNaN(value)) return '';
    const fixed = Math.max(0, value).toFixed(Math.max(0, decimals.value));
    const [integer, fraction] = fixed.split('.');
    const grouped = integer.replace(
        /\B(?=(\d{3})+(?!\d))/g,
        thousandsSeparator.value,
    );
    return decimals.value > 0
        ? `${grouped}${decimalSeparator.value}${fraction}`
        : grouped;
}

function parseFromDisplay(raw: string): number | null {
    if (!raw.trim()) return null;
    let normalized = raw.replace(
        new RegExp(escapeRegex(thousandsSeparator.value), 'g'),
        '',
    );
    normalized = normalized.replace(decimalSeparator.value, '.');
    const parsed = Number.parseFloat(normalized.replace(/[^\d.]/g, ''));
    return Number.isNaN(parsed) ? null : parsed;
}

function digitsBeforePosition(value: string, position: number): number {
    return [...value.slice(0, position)].filter((character) => /\d/.test(character))
        .length;
}

function positionAfterDigits(value: string, digitCount: number): number {
    if (digitCount <= 0) return 0;
    let seen = 0;
    for (let index = 0; index < value.length; index++) {
        if (/\d/.test(value[index])) {
            seen++;
            if (seen >= digitCount) return index + 1;
        }
    }
    return value.length;
}

function handleInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const digitsBefore = digitsBeforePosition(
        input.value,
        input.selectionStart ?? input.value.length,
    );
    const numericValue = parseFromDisplay(input.value);
    const formatted = formatToDisplay(numericValue);
    displayValue.value = formatted;
    emit('update:modelValue', numericValue);

    nextTick(() => {
        const position = positionAfterDigits(formatted, digitsBefore);
        input.setSelectionRange(position, position);
    });
}

function handleFocus(event: Event): void {
    const input = event.target as HTMLInputElement;
    nextTick(() => {
        input.setSelectionRange(displayValue.value.length, displayValue.value.length);
    });
}

function handleBlur(): void {
    displayValue.value = formatToDisplay(parseFromDisplay(displayValue.value));
}

watch(
    () => props.modelValue,
    (value) => {
        const formatted = formatToDisplay(toNumber(value));
        if (formatted !== displayValue.value) displayValue.value = formatted;
    },
    { immediate: true },
);
</script>

<template>
    <div
        :class="
            cn(
                'border-input flex h-11 w-full overflow-hidden rounded-lg border bg-white shadow-xs transition-all hover:border-emerald-300 hover:shadow-md focus-within:border-primary focus-within:ring-3 focus-within:ring-primary/20 focus-within:shadow-lg dark:bg-neutral-900 dark:hover:border-emerald-800',
                props.class,
            )
        "
    >
        <span
            class="bg-muted text-muted-foreground inline-flex items-center border-r px-3 text-sm font-semibold"
            >{{ currency.symbol }}</span
        >
        <input
            :id="id"
            :value="displayValue"
            type="text"
            inputmode="numeric"
            :placeholder="placeholder"
            :disabled="disabled"
            :class="
                cn(
                    'placeholder:text-muted-foreground min-w-0 flex-1 bg-transparent px-3 py-2 text-sm outline-none disabled:cursor-not-allowed disabled:opacity-50',
                    props.inputClass,
                )
            "
            v-bind="$attrs"
            @input="handleInput"
            @focus="handleFocus"
            @blur="handleBlur"
        />
    </div>
</template>
