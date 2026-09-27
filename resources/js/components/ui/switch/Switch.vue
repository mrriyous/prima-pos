<script setup lang="ts">
import { SwitchRoot, SwitchThumb } from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        modelValue?: boolean;
        disabled?: boolean;
        id?: string;
        name?: string;
        class?: HTMLAttributes['class'];
    }>(),
    {
        modelValue: false,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: boolean];
}>();
</script>

<template>
    <SwitchRoot
        :id="props.id"
        :model-value="props.modelValue"
        :disabled="props.disabled"
        :name="props.name"
        :class="
            cn(
                'peer inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent shadow-sm transition-colors focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:bg-primary data-[state=unchecked]:bg-slate-200',
                props.class,
            )
        "
        @update:model-value="emit('update:modelValue', $event)"
    >
        <SwitchThumb
            class="pointer-events-none block size-5 rounded-full bg-white shadow-md ring-0 transition-transform motion-reduce:transition-none data-[state=checked]:translate-x-5 data-[state=unchecked]:translate-x-0"
        />
    </SwitchRoot>
</template>
