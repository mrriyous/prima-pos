<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
    label?: string;
}>();

const { isCurrentUrl } = useCurrentUrl();
const { state } = useSidebar();
</script>

<template>
    <SidebarGroup
        class="px-2.5 py-1 group-data-[collapsible=icon]:px-2 group-data-[collapsible=icon]:py-1"
    >
        <SidebarGroupLabel
            class="px-2.5 text-[11px] font-medium tracking-normal text-white/45 group-data-[collapsible=icon]:hidden"
            >{{ label ?? 'Menu' }}</SidebarGroupLabel
        >
        <SidebarMenu class="gap-1 group-data-[collapsible=icon]:gap-y-3">
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(item.href)"
                    :tooltip="item.title"
                    class="h-auto w-full p-0"
                >
                    <Link
                        :href="item.href"
                        class="group/link relative flex w-full items-center gap-2.5 rounded-lg border px-2.5 py-2 transition-all duration-150"
                        :class="[
                            state === 'collapsed' ? 'justify-center px-2' : '',
                            isCurrentUrl(item.href)
                                ? 'border-primary/40 bg-white/10'
                                : 'border-transparent hover:bg-white/5',
                        ]"
                    >
                        <div
                            class="flex size-7 shrink-0 items-center justify-center rounded-md transition-all group-data-[collapsible=icon]:size-8"
                            :class="
                                isCurrentUrl(item.href)
                                    ? 'bg-primary shadow-sm'
                                    : 'group-hover/link:bg-white/10'
                            "
                        >
                            <component
                                :is="item.icon"
                                class="size-4 text-white/70 transition-colors group-hover/link:text-white group-data-[collapsible=icon]:size-5"
                                :class="isCurrentUrl(item.href) && 'text-white'"
                            />
                        </div>
                        <span
                            class="flex-1 text-sm font-medium text-white/80 transition-colors group-hover/link:text-white group-data-[collapsible=icon]:hidden"
                            :class="
                                isCurrentUrl(item.href) &&
                                'font-semibold text-white'
                            "
                            >{{ item.title }}</span
                        >
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
