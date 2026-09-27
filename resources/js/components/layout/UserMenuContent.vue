<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Settings } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { logout } from '@/routes';
import type { User } from '@/types';

const props = defineProps<{
    user: User;
}>();

const showAvatar = computed(
    () => Boolean(props.user.avatar_url || props.user.avatar),
);

const handleLogout = () => {
    router.flushAll();
};
</script>

<template>
    <div>
        <div class="border-b px-2.5 py-2">
            <div class="flex items-center gap-2.5">
                <Avatar class="size-9 overflow-hidden rounded-lg ring-2 ring-border">
                    <AvatarImage
                        v-if="showAvatar"
                        :src="(user.avatar_url || user.avatar)!"
                        :alt="user.name"
                    />
                    <AvatarFallback
                        class="rounded-lg bg-primary text-sm font-semibold text-primary-foreground"
                    >
                        {{ user.initials }}
                    </AvatarFallback>
                </Avatar>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-semibold">
                        {{ user.name }}
                    </div>
                    <div class="text-muted-foreground mt-0.5 truncate text-xs">
                        {{ user.email || user.username }}
                    </div>
                    <div class="text-primary mt-1 truncate text-xs font-medium">
                        {{ user.role_label }}
                    </div>
                </div>
            </div>
        </div>

        <div class="p-1">
            <DropdownMenuGroup>
                <DropdownMenuItem :as-child="true" class="rounded-md p-0">
                    <Link
                        class="hover:bg-muted flex w-full cursor-pointer items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium"
                        href="/settings"
                        prefetch
                    >
                        <div
                            class="bg-muted flex size-7 items-center justify-center rounded-md"
                        >
                            <Settings class="size-4" />
                        </div>
                        <span>Pengaturan</span>
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
        </div>

        <DropdownMenuSeparator class="my-0.5" />

        <div class="p-1">
            <DropdownMenuItem :as-child="true" class="rounded-md p-0">
                <Link
                    class="flex w-full cursor-pointer items-center gap-2.5 rounded-md px-2.5 py-2 text-sm font-medium text-red-600 hover:bg-red-50"
                    :href="logout()"
                    as="button"
                    data-test="logout-button"
                    @click="handleLogout"
                >
                    <div
                        class="flex size-7 items-center justify-center rounded-md bg-red-100"
                    >
                        <LogOut class="size-4 text-red-600" />
                    </div>
                    <span>Keluar</span>
                </Link>
            </DropdownMenuItem>
        </div>
    </div>
</template>
