<script setup lang="ts">
import { VueDatePicker } from '@vuepic/vue-datepicker';
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useClientTeleport } from '@/composables/useClientTeleport';
import { resolveDatePickerLocale } from '@/lib/datePickerLocale';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{ modelValue?: string | null; placeholder?: string; class?: HTMLAttributes['class']; disabled?: boolean; teleportTo?: string | boolean; inline?: boolean }>(), {
    modelValue: '', placeholder: 'Pilih bulan', disabled: false, teleportTo: true, inline: false,
});
const emit = defineEmits<{ (e: 'update:modelValue', value: string): void }>();
const { resolvedAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');
const { key: pickerKey, teleport } = useClientTeleport(() => (props.inline ? false : props.teleportTo));
const pickerModel = computed(() => {
    const match = props.modelValue?.match(/^(\d{4})-(\d{2})/);
    return match ? { year: Number(match[1]), month: Number(match[2]) - 1 } : { year: new Date().getFullYear(), month: new Date().getMonth() };
});
function update(value: { month: number; year: number } | null) {
    if (value) emit('update:modelValue', `${value.year}-${String(value.month + 1).padStart(2, '0')}-01`);
}
</script>
<template>
    <div class="date-picker-pos dp__main" :class="cn('w-full min-w-0', props.class, inline && 'dp-inline-only')">
        <VueDatePicker :key="pickerKey" :model-value="pickerModel" :locale="resolveDatePickerLocale()" month-picker
            :inline="inline ? { input: false } : false" :placeholder="placeholder" :disabled="disabled"
            format="MMMM yyyy" auto-apply :dark="isDark" :teleport="teleport" :clearable="!inline"
            class="dp-pos" @update:model-value="update" />
    </div>
</template>
