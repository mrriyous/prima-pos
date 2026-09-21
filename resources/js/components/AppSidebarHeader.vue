<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();
const storeIsOpen = computed(() => Boolean(page.props.activeShift));
</script>

<template>
    <header
        class="border-border/80 bg-background/95 flex min-h-16 shrink-0 flex-wrap items-center gap-3 border-b px-4 py-2.5 backdrop-blur-sm transition-[width,height] ease-linear md:px-6"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>

        <div
            v-if="storeIsOpen"
            class="ml-auto hidden items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-800 sm:flex"
        >
            <span class="size-2 rounded-full bg-emerald-600" /> Toko buka
        </div>
    </header>
</template>
