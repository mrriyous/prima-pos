<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppContent from '@/components/layout/AppContent.vue';
import AppShell from '@/components/layout/AppShell.vue';
import AppSidebar from '@/components/layout/AppSidebar.vue';
import AppSidebarHeader from '@/components/layout/AppSidebarHeader.vue';
import ConfirmDialogHost from '@/components/layout/ConfirmDialogHost.vue';
import TrialBanner from '@/components/layout/TrialBanner.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const subscription = computed(() => page.props.saas?.subscription ?? null);
const canPay = computed(() =>
    (page.props.auth?.permissions ?? []).includes('store.manage'),
);
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div class="mt-16 min-w-0">
                <TrialBanner
                    v-if="
                        subscription?.status === 'trialing' &&
                        subscription.permits_pos_operations
                    "
                    :trial-ends-at="subscription.trial_ends_at"
                    :can-upgrade="canPay"
                />
                <div
                    v-else-if="subscription && !subscription.permits_pos_operations"
                    class="border-destructive/30 bg-destructive/5 text-destructive mx-4 mt-4 flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm sm:mx-6 lg:mx-8"
                    role="alert"
                >
                    <span class="font-medium">Langganan tidak aktif</span>
                    <Button v-if="canPay" size="sm" as-child>
                        <Link href="/settings/subscription">Bayar</Link>
                    </Button>
                </div>
                <slot />
            </div>
        </AppContent>
        <ConfirmDialogHost />
        <Toaster />
    </AppShell>
</template>
