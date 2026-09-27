<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, LogOut, Printer } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import ConfirmDialogHost from '@/components/layout/ConfirmDialogHost.vue';
import { logout } from '@/routes';
import { edit as editPrinter } from '@/routes/printer';

const page = usePage();
const user = computed(() => page.props.auth.user);
const activeShift = computed(() => page.props.activeShift);
const selectedPosMachine = computed(() => page.props.selectedPosMachine);
const currentPath = computed(() => page.url.split('?')[0]);
const stationLabel = computed(
    () =>
        selectedPosMachine.value?.code ??
        activeShift.value?.pos_machine_name ??
        null,
);
const now = ref(Date.now());
let durationTimer: ReturnType<typeof setInterval> | undefined;
const shiftDuration = computed(() => {
    if (!activeShift.value) {
        return null;
    }

    const opened = new Date(activeShift.value.opened_at_iso).getTime();
    const minutes = Math.max(0, Math.floor((now.value - opened) / 60000));
    const hours = Math.floor(minutes / 60);
    const remaining = minutes % 60;

    return hours > 0 ? `${hours}j ${remaining}m` : `${remaining}m`;
});

const operations = [
    { label: 'Transaksi', href: '/pos' },
    { label: 'Riwayat', href: '/sales' },
    { label: 'Shift', href: '/store-operations' },
];

function isActive(href: string): boolean {
    return href === '/pos'
        ? currentPath.value === href
        : currentPath.value.startsWith(href);
}

function handleLogout(): void {
    router.flushAll();
}

onMounted(() => {
    durationTimer = setInterval(() => (now.value = Date.now()), 60000);
});

onBeforeUnmount(() => {
    if (durationTimer) {
        clearInterval(durationTimer);
    }
});
</script>

<template>
    <div class="bg-background min-h-svh">
        <header class="cashier-header">
            <div class="flex h-full items-stretch px-3 sm:px-5">
                <Link
                    href="/pos"
                    class="flex shrink-0 items-center gap-2.5 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none"
                >
                    <AppLogoIcon class="size-8" />
                    <span class="hidden text-sm font-semibold sm:inline">{{
                        page.props.business?.name ?? page.props.name
                    }}</span>
                </Link>

                <nav
                    class="ml-4 flex min-w-0 items-stretch sm:ml-6"
                    aria-label="Operasional kasir"
                >
                    <Link
                        v-for="item in operations"
                        :key="item.href"
                        :href="item.href"
                        class="cashier-nav-link"
                        :class="{
                            'cashier-nav-link-active': isActive(item.href),
                        }"
                    >
                        {{ item.label }}
                    </Link>
                </nav>

                <div class="ml-auto flex h-full min-w-0 items-stretch">
                    <div class="cashier-meta">
                        <div v-if="stationLabel" class="cashier-meta-item">
                            <span class="cashier-meta-label">Mesin</span>
                            <span class="cashier-meta-value">{{
                                stationLabel
                            }}</span>
                        </div>
                        <div class="cashier-meta-item">
                            <span class="cashier-meta-label">Mulai</span>
                            <span
                                v-if="activeShift"
                                class="cashier-meta-value tabular-nums"
                                >{{ activeShift.opened_at_short }}</span
                            >
                            <Link
                                v-else
                                href="/store-operations"
                                class="cashier-meta-value text-amber-200 hover:text-amber-100"
                            >
                                Buka Shift
                            </Link>
                        </div>
                        <div v-if="shiftDuration" class="cashier-meta-item">
                            <span class="cashier-meta-label">Durasi</span>
                            <span class="cashier-meta-value tabular-nums">{{
                                shiftDuration
                            }}</span>
                        </div>
                    </div>
                    <Link
                        v-if="!activeShift"
                        href="/store-operations"
                        class="flex items-center px-3 text-sm text-amber-200 hover:text-amber-100 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none sm:hidden"
                    >
                        Buka Shift
                    </Link>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="cashier-meta-item max-w-44 text-left hover:bg-white/5 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none"
                                aria-label="Menu operator"
                            >
                                <span class="cashier-meta-label">Kasir</span>
                                <span
                                    class="cashier-meta-value inline-flex items-center gap-1"
                                >
                                    <span class="truncate">{{
                                        user.name
                                    }}</span>
                                    <ChevronDown
                                        class="size-3.5 shrink-0 text-white/45"
                                    />
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <DropdownMenuLabel>
                                <span class="block truncate text-sm">{{
                                    user.name
                                }}</span>
                                <span
                                    class="text-muted-foreground block text-xs font-normal"
                                    >@{{ user.username }}</span
                                >
                            </DropdownMenuLabel>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem :as-child="true">
                                <Link
                                    :href="editPrinter()"
                                    class="w-full cursor-pointer"
                                >
                                    <Printer class="mr-2 size-4" />Printer struk
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem :as-child="true">
                                <Link
                                    :href="logout()"
                                    as="button"
                                    class="w-full cursor-pointer"
                                    data-test="cashier-logout-button"
                                    @click="handleLogout"
                                >
                                    <LogOut class="mr-2 size-4" />Keluar
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </header>

        <main class="flex min-h-[calc(100svh-4rem)] min-w-0 flex-col">
            <slot />
        </main>
        <ConfirmDialogHost />
        <Toaster />
    </div>
</template>
