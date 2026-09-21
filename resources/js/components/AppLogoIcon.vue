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
    }>(),
    {
        variant: 'icon',
    },
);

const src = computed(() =>
    props.variant === 'full'
        ? '/assets/images/prima_pos_logo_full.png'
        : '/assets/images/prima_pos_logo.png',
);
</script>

<template>
    <img :src="src" alt="PrimaPOS" :class="className" v-bind="$attrs" />
</template>
