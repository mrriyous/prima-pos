<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ProfileCenter from '@/components/ProfileCenter.vue';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Profil saya', href: '/settings/profile' }],
    },
});
</script>

<template>
    <Head title="Profil saya" />
    <ProfileCenter />
</template>
