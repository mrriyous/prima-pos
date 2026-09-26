<script setup lang="ts">
import type { TextareaHTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{ class?: TextareaHTMLAttributes['class'] }>();
const model = defineModel<string | number | null>();
</script>

<template>
    <textarea
        v-model="model"
        data-slot="textarea"
        :class="cn('border-input bg-white ring-offset-background placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/20 flex min-h-24 w-full rounded-lg border px-4 py-3 text-sm shadow-xs transition-[border-color,box-shadow] outline-none hover:border-emerald-300 hover:shadow-sm focus-visible:ring-3 disabled:cursor-not-allowed disabled:opacity-50', props.class)"
    />
</template>
