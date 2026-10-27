<script setup lang="ts">
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
</script>

<template>
    <AppLogoIcon
        class="hidden size-8 shrink-0 group-data-[collapsible=icon]:block"
    />
    <AppLogoIcon
        variant="full"
        on-dark
        class="h-8 w-auto max-w-full group-data-[collapsible=icon]:hidden"
    />
</template>
