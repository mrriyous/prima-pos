<script setup lang="ts">
import { VueDatePicker } from '@vuepic/vue-datepicker';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useClientTeleport } from '@/composables/useClientTeleport';
import { resolveDatePickerLocale } from '@/lib/datePickerLocale';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{ modelValue?: string | null; placeholder?: string; class?: HTMLAttributes['class']; disabled?: boolean; teleportTo?: string | boolean; inline?: boolean }>(), {
    modelValue: '', placeholder: 'Pilih minggu', disabled: false, teleportTo: true, inline: false,
});
const emit = defineEmits<{ (e: 'update:modelValue', value: string): void }>();
const { resolvedAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');
const { key: pickerKey, teleport } = useClientTeleport(() => (props.inline ? false : props.teleportTo));
function startOfWeek(value: Date) {
    const date = new Date(value);
    date.setDate(date.getDate() - ((date.getDay() + 6) % 7));
    date.setHours(0, 0, 0, 0);
    return date;
}
function endOfWeek(value: Date) { const date = startOfWeek(value); date.setDate(date.getDate() + 6); return date; }
const toYmd = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const pickerModel = computed<[Date, Date]>(() => {
    const parsed = props.modelValue ? new Date(`${props.modelValue}T12:00:00`) : new Date();
    const date = Number.isNaN(parsed.getTime()) ? new Date() : parsed;
    return [startOfWeek(date), endOfWeek(date)];
});
const dateFormatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
function update(value: [Date, Date] | null) { if (value?.[0]) emit('update:modelValue', toYmd(startOfWeek(value[0]))); }
function formatRange(dates: Date[]) { return dates.length ? dates.map((date) => dateFormatter.format(date)).join(' – ') : ''; }
</script>
<template>
    <div class="date-picker-pos dp__main" :class="cn('w-full min-w-0', props.class, inline && 'dp-inline-only')">
        <VueDatePicker :key="pickerKey" :model-value="pickerModel" :locale="resolveDatePickerLocale()" week-picker :week-start="1"
            :inline="inline ? { input: false } : false" :placeholder="placeholder" :disabled="disabled"
            :formats="{ input: formatRange }" :time-config="{ enableTimePicker: false }" auto-apply :dark="isDark"
            :teleport="teleport" :clearable="!inline" class="dp-pos" @update:model-value="update" />
    </div>
</template>
