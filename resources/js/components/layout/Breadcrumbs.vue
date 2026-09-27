<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

type Props = {
    breadcrumbs: BreadcrumbItemType[];
};

defineProps<Props>();
</script>

<template>
    <Breadcrumb class="min-w-0">
        <BreadcrumbList>
            <template v-for="(item, index) in breadcrumbs" :key="index">
                <BreadcrumbItem>
                    <template
                        v-if="index !== breadcrumbs.length - 1 && item.href"
                    >
                        <BreadcrumbLink as-child>
                            <Link class="font-semibold" :href="item.href">{{
                                item.title
                            }}</Link>
                        </BreadcrumbLink>
                    </template>
                    <template v-else>
                        <BreadcrumbPage class="font-semibold">{{
                            item.title
                        }}</BreadcrumbPage>
                    </template>
                </BreadcrumbItem>
                <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
            </template>
        </BreadcrumbList>
    </Breadcrumb>
</template>
