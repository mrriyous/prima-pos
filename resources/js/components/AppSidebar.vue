<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Boxes,
    Tags,
    LayoutDashboard,
    Monitor,
    Package,
    ReceiptText,
    Store,
    UsersRound,
    WalletCards,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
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
            },
        ];
    });
}

const operations = computed(() =>
    visible([
        { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
        {
            title: 'Penjualan',
            href: '/sales',
            icon: ReceiptText,
            ability: 'sales.view',
        },
        {
            title: 'Laporan Shift',
            href: '/shifts',
            icon: WalletCards,
            ability: 'shifts.supervise',
        },
    ]),
);

const management = computed(() =>
    visible([
        {
            title: 'Produk',
            href: '/products',
            icon: Package,
            ability: 'catalog.manage',
        },
        {
            title: 'Inventory',
            icon: Boxes,
            children: [
                {
                    title: 'Balance Inventory',
                    href: '/inventory',
                    ability: 'inventory.manage',
                },
                {
                    title: 'Penerimaan Barang',
                    href: '/stock-receivings',
                    ability: 'stock-receiving.view',
                },
                {
                    title: 'Stock Movements',
                    href: '/inventory/movements',
                    ability: 'inventory.manage',
                },
            ],
        },
        {
            title: 'Cetak label',
            href: '/label-printing',
            icon: Tags,
            ability: 'labels.print',
        },
        {
            title: 'Mesin POS',
            href: '/pos-machines',
            icon: Monitor,
            ability: 'pos_machines.manage',
        },
        {
            title: 'Lokasi',
            href: '/locations',
            icon: Store,
            ability: 'branches.manage',
        },
        {
            title: 'Pengguna',
            href: '/team',
            icon: UsersRound,
            ability: 'team.manage',
        },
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
        </SidebarHeader>
        <SidebarContent>
            <NavMain :items="operations" label="Operasional" />
            <NavMain :items="management" label="Pengelolaan" />
        </SidebarContent>
        <SidebarFooter
            class="border-white/10 px-2.5 pb-3 group-data-[collapsible=icon]:px-2"
        >
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
