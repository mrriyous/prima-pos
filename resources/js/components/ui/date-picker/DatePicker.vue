<script setup lang="ts">
import { VueDatePicker } from '@vuepic/vue-datepicker';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useClientTeleport } from '@/composables/useClientTeleport';
import { resolveDatePickerLocale } from '@/lib/datePickerLocale';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{
    modelValue?: string | null;
    placeholder?: string;
    class?: HTMLAttributes['class'];
    disabled?: boolean;
    minDate?: Date | string | null;
    maxDate?: Date | string | null;
    teleportTo?: string | boolean;
    inline?: boolean;
    highlightedRange?: { from: string; to: string } | null;
}>(), {
    modelValue: '', placeholder: 'Pilih tanggal', disabled: false,
    minDate: undefined, maxDate: undefined, teleportTo: true,
    inline: false, highlightedRange: null,
});

const emit = defineEmits<{ (e: 'update:modelValue', value: string): void }>();
const { resolvedAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');
const { key: pickerKey, teleport } = useClientTeleport(() => (props.inline ? false : props.teleportTo));

function normalizeDate(value: Date | string | null | undefined) {
    if (!value) return undefined;
    if (value instanceof Date) return value;
    const date = new Date(`${value}T12:00:00`);
    return Number.isNaN(date.getTime()) ? undefined : date;
}

const highlightConfig = computed(() => {
    const range = props.highlightedRange;
    if (!range?.from || !range.to) return undefined;
    const from = normalizeDate(range.from);
    const to = normalizeDate(range.to);
    if (!from || !to) return undefined;
    const dates: Date[] = [];
    const cursor = new Date(from);
    while (cursor.getTime() <= to.getTime()) {
        dates.push(new Date(cursor));
        cursor.setDate(cursor.getDate() + 1);
    }
    return { dates };
});
</script>

<template>
    <div class="date-picker-pos dp__main" :class="cn('w-full min-w-0', props.class, inline && 'dp-inline-only dp-inline-flush')">
        <VueDatePicker
            :key="pickerKey"
            :model-value="modelValue"
            :locale="resolveDatePickerLocale()"
            :inline="inline ? { input: false } : undefined"
            :placeholder="placeholder"
            :disabled="disabled"
            :min-date="normalizeDate(minDate)"
            :max-date="normalizeDate(maxDate)"
            :highlight="highlightConfig"
            model-type="yyyy-MM-dd"
            :time-config="{ enableTimePicker: false }"
            :formats="{ input: 'dd/MM/yyyy' }"
            auto-apply
            :dark="isDark"
            :teleport="teleport"
            :clearable="!inline"
            class="dp-pos"
            @update:model-value="emit('update:modelValue', $event ?? '')"
        />
    </div>
</template>
