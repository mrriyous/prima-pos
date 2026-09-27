<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3";
import {
    ArrowLeftRight,
    Boxes,
    CalendarClock,
    FolderTree,
    LayoutDashboard,
    MonitorSmartphone,
    Package,
    PackagePlus,
    ReceiptText,
    Settings,
    ShoppingCart,
    Tags,
    UserRound,
    UsersRound,
    Warehouse,
} from "@lucide/vue";
import AppLogo from "@/components/layout/AppLogo.vue";
import LocationSwitcher from "@/components/layout/LocationSwitcher.vue";
import NavMain from "@/components/layout/NavMain.vue";
import { Sidebar, SidebarContent, SidebarHeader } from "@/components/ui/sidebar";
import { dashboard } from "@/routes";
import type { NavItem } from "@/types";
import { computed } from "vue";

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

const mainNavigation = computed(() =>
    visible([
        { title: "Dashboard", href: dashboard(), icon: LayoutDashboard },
        {
            title: "Transaksi",
            href: "/sales",
            icon: ReceiptText,
            children: [
                {
                    title: "Penjualan",
                    href: "/sales",
                    icon: ShoppingCart,
                    ability: "sales.view",
                },
                {
                    title: "Laporan Shift",
                    href: "/shifts",
                    icon: CalendarClock,
                    ability: "shifts.supervise",
                },
            ],
        },
        {
            title: "Produk & Stok",
            icon: Boxes,
            children: [
                {
                    title: "Produk",
                    href: "/products",
                    icon: Package,
                    ability: "catalog.manage",
                },
                {
                    title: "Kategori",
                    href: "/product-categories",
                    icon: FolderTree,
                    ability: "catalog.manage",
                },
                {
                    title: "Saldo & mutasi",
                    href: "/inventory",
                    icon: Warehouse,
                    ability: "inventory.manage",
                },
                {
                    title: "Penerimaan Stok",
                    href: "/stock-receivings",
                    icon: PackagePlus,
                    ability: "stock-receiving.view",
                },
                {
                    title: "Riwayat mutasi",
                    href: "/inventory/movements",
                    icon: ArrowLeftRight,
                    ability: "inventory.manage",
                },
                {
                    title: "Cetak label",
                    href: "/label-printing",
                    icon: Tags,
                    ability: "labels.print",
                },
            ],
        },
        {
            title: "Tim & Perangkat",
            href: "/team",
            icon: UsersRound,
            children: [
                {
                    title: "Pengguna",
                    href: "/team",
                    icon: UserRound,
                    ability: "team.manage",
                },
                {
                    title: "Mesin POS",
                    href: "/pos-machines",
                    icon: MonitorSmartphone,
                    ability: "pos_machines.manage",
                },
            ],
        },
        { title: "Pengaturan", href: "/settings", icon: Settings },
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
