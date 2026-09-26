<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import ConfirmDialogHost from '@/components/ConfirmDialogHost.vue';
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
const trialDaysLeft = computed(() => {
    const end = subscription.value?.trial_ends_at;
    if (!end) return 0;
    return Math.max(
        0,
        Math.ceil((new Date(end).getTime() - Date.now()) / 86_400_000),
    );
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div
                v-if="
                    subscription?.status === 'trialing' &&
                    subscription.permits_pos_operations
                "
                class="mx-4 mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 sm:mx-6 lg:mx-8"
                role="status"
            >
                Trial PrimaPOS tersisa
                <strong>{{ trialDaysLeft }} hari</strong>. Paket mencakup
                {{ subscription.seat_quantity }} Mesin POS; berikutnya Rp99.000
                per mesin per bulan.
            </div>
            <div
                v-else-if="subscription && !subscription.permits_pos_operations"
                class="border-destructive/30 bg-destructive/5 text-destructive mx-4 mt-4 rounded-xl border px-4 py-3 text-sm sm:mx-6 lg:mx-8"
                role="alert"
            >
                Langganan tidak aktif. Data dan pengaturan tetap dapat diakses,
                tetapi operasional POS dihentikan sampai langganan diaktifkan.
            </div>
            <slot />
        </AppContent>
        <ConfirmDialogHost />
        <Toaster />
    </AppShell>
</template>
