<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';

defineOptions({
    inheritAttrs: false,
});

const props = withDefaults(
    defineProps<{
        className?: HTMLAttributes['class'];
        variant?: 'icon' | 'full';
        onDark?: boolean;
    }>(),
    {
        variant: 'icon',
        onDark: false,
    },
);

const src = computed(() => {
    if (props.variant === 'icon') {
        return '/assets/images/prima_pos_logo.png';
    }

    return props.onDark
        ? '/assets/images/PrimaPosHorizontal2.png'
        : '/assets/images/PrimaPosHorizontal.png';
});
</script>

<template>
    <img :src="src" alt="PrimaPOS" :class="className" v-bind="$attrs" />
</template>
