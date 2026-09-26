<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const { isCurrentOrParentUrl } = useCurrentUrl();
const page = usePage();

const canManageStore = computed(() =>
    (page.props.auth.permissions ?? []).includes('store.manage'),
);

const sidebarNavItems = computed((): NavItem[] => {
    const items: NavItem[] = [];

    if (canManageStore.value) {
        items.push({
            title: 'Bisnis',
            href: '/settings/business',
        });
        items.push({
            title: 'Struk',
            href: '/settings/receipt',
        });
        items.push({
            title: 'Pembayaran',
            href: '/settings/payment-methods',
        });
    }

    items.push({
        title: 'Keamanan',
        href: editSecurity(),
    });

    return items;
});

const wideContent = computed(
    () =>
        isCurrentOrParentUrl('/settings/receipt') ||
        isCurrentOrParentUrl('/settings/payment-methods'),
);
</script>

<template>
    <div class="px-4 py-6">
        <Heading
            title="Pengaturan"
            description="Kelola data bisnis, struk, dan keamanan akun Anda"
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <nav
                    class="flex flex-col space-y-1 space-x-0"
                    aria-label="Pengaturan"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href!)"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            { 'bg-muted': isCurrentOrParentUrl(item.href!) },
                        ]"
                        as-child
                    >
                        <Link :href="item.href!">
                            <component
                                v-if="item.icon"
                                :is="item.icon"
                                class="h-4 w-4"
                            />
                            {{ item.title }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div
                class="flex-1"
                :class="wideContent ? 'md:max-w-4xl' : 'md:max-w-2xl'"
            >
                <section
                    class="space-y-12"
                    :class="wideContent ? 'max-w-4xl' : 'max-w-xl'"
                >
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
