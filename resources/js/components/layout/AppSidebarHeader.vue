<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Breadcrumbs from '@/components/layout/Breadcrumbs.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import UserMenuContent from '@/components/layout/UserMenuContent.vue';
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
const user = computed(() => page.props.auth.user);
const showAvatar = computed(
    () => Boolean(user.value.avatar_url || user.value.avatar),
);
const storeIsOpen = computed(() => Boolean(page.props.activeShift));
const { state: sidebarState } = useSidebar();
const headerLeftClass = computed(() =>
    sidebarState.value === 'collapsed'
        ? 'md:left-(--sidebar-width-icon)'
        : 'md:left-(--sidebar-width)',
);
</script>

<template>
    <header
        class="fixed top-0 right-0 left-0 z-40 flex h-16 shrink-0 items-center gap-2 border-b bg-white px-4 transition-all duration-200 ease-linear"
        :class="headerLeftClass"
    >
        <div class="relative z-10 flex w-full min-w-0 items-center justify-between gap-4">
            <div class="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                <SidebarTrigger
                    class="-ml-1 h-10 w-10 shrink-0 transition-colors hover:bg-sidebar-accent/50 min-[768px]:h-7 min-[768px]:w-7"
                />
                <div
                    v-if="breadcrumbs && breadcrumbs.length > 0"
                    class="min-w-0 flex-1 overflow-hidden"
                >
                    <Breadcrumbs :breadcrumbs="breadcrumbs" />
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <div
                    v-if="storeIsOpen"
                    class="hidden items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-800 sm:flex"
                >
                    <span class="size-2 rounded-full bg-emerald-600" />
                    Toko buka
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            class="relative h-9 w-auto rounded-lg px-2 transition-colors hover:bg-sidebar-accent/50"
                        >
                            <Avatar class="size-7 overflow-hidden rounded-lg">
                                <AvatarImage
                                    v-if="showAvatar"
                                    :src="(user.avatar_url || user.avatar)!"
                                    :alt="user.name"
                                />
                                <AvatarFallback
                                    class="rounded-lg bg-primary text-xs font-medium text-primary-foreground"
                                >
                                    {{ user.initials }}
                                </AvatarFallback>
                            </Avatar>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        class="w-72 overflow-hidden rounded-xl border p-0 shadow-xl"
                        align="end"
                        :side-offset="8"
                    >
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    </header>
</template>
