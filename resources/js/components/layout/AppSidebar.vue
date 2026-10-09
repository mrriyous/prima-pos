<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Banknote,
    BarChart3,
    CalendarClock,
    ChartColumn,
    ClipboardCheck,
    FolderTree,
    Grid2x2,
    Grid2x2Check,
    LayoutDashboard,
    LayoutList,
    ListClock,
    MonitorSmartphone,
    Package,
    PackageMinus,
    PackageOpen,
    PackagePlus,
    ReceiptText,
    RotateCcw,
    Settings,
    SlidersHorizontal,
    Tags,
    UserRound,
    Users,
    UsersRound,
    Warehouse,
} from '@lucide/vue';
import AppLogo from '@/components/layout/AppLogo.vue';
import LocationSwitcher from '@/components/layout/LocationSwitcher.vue';
import NavMain from '@/components/layout/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';
import { computed } from 'vue';

type GuardedNavItem = NavItem & {
    ability?: string;
    children?: GuardedNavItem[];
};

const page = usePage();
const permissions = computed(() => page.props.auth.permissions as string[]);

function visible(items: GuardedNavItem[]): NavItem[] {
    return items.flatMap((item) => {
        if (item.children?.length) {
            const children = visible(item.children);
            if (!children.length) {
                return [];
            }

            return [
                {
                    title: item.title,
                    href: item.href,
                    icon: item.icon,
                    badge: item.badge,
                    children,
                },
            ];
        }

        if (item.ability && !permissions.value.includes(item.ability)) {
            return [];
        }

        return [
            {
                title: item.title,
                href: item.href,
                icon: item.icon,
                badge: item.badge,
            },
        ];
    });
}

const mainNavigation = computed(() =>
    visible([
        { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
        {
            title: 'Transaksi',
            href: '/sales',
            icon: ReceiptText,
            children: [
                {
                    title: 'Riwayat Transaksi',
                    href: '/sales',
                    icon: ReceiptText,
                    ability: 'sales.view',
                },
                {
                    title: 'Retur & Refund',
                    href: '/returns',
                    icon: RotateCcw,
                    ability: 'returns.manage',
                    badge: 'Segera',
                },
            ],
        },
        {
            title: 'Katalog',
            icon: LayoutList,
            children: [
                {
                    title: 'Produk',
                    href: '/products',
                    icon: Package,
                    ability: 'catalog.manage',
                },
                {
                    title: 'Kategori',
                    href: '/product-categories',
                    icon: FolderTree,
                    ability: 'catalog.manage',
                },
                {
                    title: 'Cetak Label',
                    href: '/label-printing',
                    icon: Tags,
                    ability: 'labels.print',
                },
            ],
        },
        {
            title: 'Inventory',
            icon: Warehouse,
            children: [
                {
                    title: 'Dashboard',
                    href: '/inventory',
                    icon: ChartColumn,
                    ability: 'inventory.manage',
                },
                {
                    title: 'Penerimaan Stok',
                    href: '/stock-receivings',
                    icon: PackageOpen,
                    ability: 'stock-receiving.view',
                },
                {
                    title: 'Penyesuaian Stok',
                    href: '/inventory/adjustments',
                    icon: SlidersHorizontal,
                    ability: 'inventory.manage',
                },
                {
                    title: 'Stok Opname',
                    href: '/inventory/stock-opnames',
                    icon: Grid2x2Check,
                    ability: 'inventory.manage',
                },
                {
                    title: 'Riwayat Mutasi Stok',
                    href: '/inventory/movements',
                    icon: ListClock,
                    ability: 'inventory.manage',
                },
            ],
        },
        {
            title: 'Shift & Kas',
            href: '/shifts',
            icon: CalendarClock,
            children: [
                {
                    title: 'Riwayat Shift',
                    href: '/shifts',
                    icon: CalendarClock,
                    ability: 'shifts.supervise',
                },
                {
                    title: 'Kas Masuk & Keluar',
                    href: '/cash-movements',
                    icon: Banknote,
                    ability: 'shifts.supervise',
                    badge: 'Segera',
                },
            ],
        },
        {
            title: 'Laporan',
            href: '/reports',
            icon: BarChart3,
            ability: 'reports.view',
        },
        {
            title: 'Pelanggan',
            href: '/customers',
            icon: Users,
            ability: 'customers.manage',
            badge: 'Segera',
        },
        {
            title: 'Tim & Perangkat',
            href: '/team',
            icon: UsersRound,
            children: [
                {
                    title: 'Pengguna',
                    href: '/team',
                    icon: UserRound,
                    ability: 'team.manage',
                },
                {
                    title: 'Mesin POS',
                    href: '/pos-machines',
                    icon: MonitorSmartphone,
                    ability: 'pos_machines.manage',
                },
            ],
        },
        { title: 'Pengaturan', href: '/settings', icon: Settings },
    ]),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader
            class="px-4 py-4 group-data-[collapsible=icon]:px-2 group-data-[collapsible=icon]:py-3"
        >
            <Link
                :href="dashboard()"
                class="flex items-center justify-center rounded-lg p-2 group-data-[collapsible=icon]:mx-auto group-data-[collapsible=icon]:size-8 group-data-[collapsible=icon]:p-0"
            >
                <AppLogo />
            </Link>
            <LocationSwitcher />
        </SidebarHeader>
        <SidebarContent>
            <NavMain :items="mainNavigation" />
        </SidebarContent>
    </Sidebar>
    <slot />
</template>
