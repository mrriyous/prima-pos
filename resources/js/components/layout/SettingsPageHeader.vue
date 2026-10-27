<script setup lang="ts">
defineProps<{ title: string; description: string }>();
</script>

<template>
    <header>
        <h1 class="text-2xl font-bold tracking-tight">{{ title }}</h1>
        <p class="text-muted-foreground mt-1 text-sm">{{ description }}</p>
    </header>
</template>
