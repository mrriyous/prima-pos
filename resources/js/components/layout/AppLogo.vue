<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';

const name = usePage().props.name;
</script>

<template>
    <AppLogoIcon class="size-9 shrink-0 group-data-[collapsible=icon]:size-8" />
    <div
        class="ml-2 grid flex-1 text-left text-sm text-white group-data-[collapsible=icon]:hidden"
    >
        <span class="truncate text-base leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>
