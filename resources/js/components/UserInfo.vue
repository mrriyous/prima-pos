<script setup lang="ts">
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';

type Props = {
    user: User;
    showEmail?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

// Compute whether we should show the avatar image
const showAvatar = computed(() =>
    Boolean(props.user.avatar_url || props.user.avatar),
);
</script>

<template>
    <Avatar class="size-9 overflow-hidden rounded-lg ring-1 ring-white/15">
        <AvatarImage
            v-if="showAvatar"
            :src="(user.avatar_url || user.avatar)!"
            :alt="user.name"
        />
        <AvatarFallback class="bg-primary rounded-lg font-semibold text-white">
            {{ getInitials(user.name) }}
        </AvatarFallback>
    </Avatar>

    <div
        class="grid flex-1 text-left text-sm leading-tight group-data-[collapsible=icon]:hidden"
    >
        <span class="truncate font-medium">{{ user.name }}</span>
        <span v-if="showEmail" class="text-muted-foreground truncate text-xs">{{
            user.email || user.username
        }}</span>
    </div>
</template>
