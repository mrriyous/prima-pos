<script setup lang="ts">
import { VueDatePicker } from '@vuepic/vue-datepicker';
import type { HTMLAttributes } from 'vue';
import { computed, ref, watch } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useClientTeleport } from '@/composables/useClientTeleport';
import { resolveDatePickerLocale } from '@/lib/datePickerLocale';
import { cn } from '@/lib/utils';

export interface DateRangeValue { from: string; to: string }
export interface DateRangePreset extends DateRangeValue { label: string }
const props = withDefaults(defineProps<{
    modelValue?: DateRangeValue | null;
    placeholder?: string;
    class?: HTMLAttributes['class'];
    disabled?: boolean;
    teleportTo?: string | boolean;
    presets?: DateRangePreset[];
}>(), {
    modelValue: () => ({ from: '', to: '' }),
    placeholder: 'Pilih rentang tanggal', disabled: false, teleportTo: true,
    presets: () => [],
});
const emit = defineEmits<{ (e: 'update:modelValue', value: DateRangeValue): void }>();
const { resolvedAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');
const { key: pickerKey, teleport } = useClientTeleport(() => props.teleportTo);
const internalRange = ref<[Date, Date] | undefined>();
const pendingStart = ref<Date | null>(null);
const toDate = (value: string) => value ? new Date(`${value}T12:00:00`) : null;
const toYmd = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const presetDates = computed(() => props.presets.map((preset) => ({
    label: preset.label,
    value: [toDate(preset.from), toDate(preset.to)] as Date[],
})));

watch(() => [props.modelValue?.from, props.modelValue?.to], () => {
    const from = toDate(props.modelValue?.from ?? '');
    const to = toDate(props.modelValue?.to ?? '');
    if (from && to) internalRange.value = from <= to ? [from, to] : [to, from];
    else if (from) internalRange.value = [from, from];
    else if (to) internalRange.value = [to, to];
    else internalRange.value = undefined;
}, { immediate: true });

function commit(from: Date, to: Date) {
    const [start, end] = from <= to ? [from, to] : [to, from];
    internalRange.value = [start, end];
    emit('update:modelValue', { from: toYmd(start), to: toYmd(end) });
}
function onUpdate(value: unknown) {
    if (Array.isArray(value) && value[0] instanceof Date && value[1] instanceof Date) commit(value[0], value[1]);
}
function onRangeEnd(date: Date) {
    if (pendingStart.value) commit(pendingStart.value, date);
    else commit(date, date);
    pendingStart.value = null;
}
function clear() {
    internalRange.value = undefined;
    pendingStart.value = null;
    emit('update:modelValue', { from: '', to: '' });
}
</script>

<template>
    <div class="date-picker-pos dp__main" :class="cn('w-full min-w-0', props.class)">
        <VueDatePicker
            :key="pickerKey"
            :model-value="internalRange"
            :locale="resolveDatePickerLocale()"
            range multi-calendars :placeholder="placeholder" :disabled="disabled"
            model-type="date" :formats="{ input: 'dd/MM/yyyy' }"
            :time-config="{ enableTimePicker: false }" auto-apply :dark="isDark"
            :teleport="teleport" clearable class="dp-pos"
            :preset-dates="presetDates"
            @update:model-value="onUpdate"
            @range-start="pendingStart = $event"
            @range-end="onRangeEnd"
            @cleared="clear"
        />
    </div>
</template>
