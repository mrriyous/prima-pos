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
const showAvatar = computed(() =>
    Boolean(user.value.avatar_url || user.value.avatar),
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
        class="bg-background/90 fixed top-0 right-0 left-0 z-40 flex h-16 shrink-0 items-center gap-2 border-b px-4 backdrop-blur-xl transition-all duration-200 ease-linear"
        :class="headerLeftClass"
    >
        <div
            class="relative z-10 flex w-full min-w-0 items-center justify-between gap-4"
        >
            <div class="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                <SidebarTrigger
                    class="hover:bg-accent -ml-1 h-10 w-10 shrink-0 transition-colors min-[768px]:h-8 min-[768px]:w-8"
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
                    class="bg-primary/35 text-foreground border-primary hidden rounded-full border px-3 py-1.5 text-xs font-semibold sm:block"
                >
                    Toko buka
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            class="hover:bg-accent relative h-9 w-auto rounded-lg px-2 shadow-none transition-colors"
                        >
                            <Avatar class="size-7 overflow-hidden rounded-lg">
                                <AvatarImage
                                    v-if="showAvatar"
                                    :src="(user.avatar_url || user.avatar)!"
                                    :alt="user.name"
                                />
                                <AvatarFallback
                                    class="bg-primary text-primary-foreground rounded-lg text-xs font-medium"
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
