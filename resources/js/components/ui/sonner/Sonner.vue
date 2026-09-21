<script lang="ts" setup>
import type { ToasterProps } from 'vue-sonner';
import {
    Check,
    InfoIcon,
    Loader2Icon,
    OctagonXIcon,
    TriangleAlertIcon,
    XIcon,
} from '@lucide/vue';
import { Toaster as Sonner } from 'vue-sonner';
import { cn } from '@/lib/utils';

const props = defineProps<ToasterProps>();

const toastOptions = {
    classes: {
        toast: 'items-start',
        title: 'text-sm font-semibold tracking-tight',
        description: 'text-sm leading-5',
        success: 'shadow-lg shadow-emerald-900/10',
    },
};
</script>

<template>
    <Sonner
        :class="cn('toaster group', props.class)"
        :style="{
            '--normal-bg': 'var(--popover)',
            '--normal-text': 'var(--popover-foreground)',
            '--normal-border': 'var(--border)',
            '--border-radius': 'var(--radius)',
            '--success-bg': 'hsl(152 45% 94%)',
            '--success-border': 'color-mix(in oklab, var(--primary) 28%, white)',
            '--success-text': '#047857',
        }"
        v-bind="props"
        theme="light"
        rich-colors
        :toast-options="toastOptions"
    >
        <template #success-icon>
            <Check class="size-4" :stroke-width="2.75" />
        </template>
        <template #info-icon>
            <InfoIcon class="size-4" />
        </template>
        <template #warning-icon>
            <TriangleAlertIcon class="size-4" />
        </template>
        <template #error-icon>
            <OctagonXIcon class="size-4" />
        </template>
        <template #loading-icon>
            <div>
                <Loader2Icon class="size-4 animate-spin" />
            </div>
        </template>
        <template #close-icon>
            <XIcon class="size-4" />
        </template>
    </Sonner>
</template>
