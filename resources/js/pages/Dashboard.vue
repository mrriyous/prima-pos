<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Banknote,
    Boxes,
    CheckCircle2,
    Clock3,
    PackageCheck,
    ReceiptText,
    ShoppingCart,
    TrendingUp,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ShiftForceStopDialog from '@/components/ShiftForceStopDialog.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type Summary = {
    net_sales: string;
    transaction_count: number;
    average_sale: string;
    low_stock_count: number;
    product_count: number;
};
type RecentSale = {
    id: number;
    invoice_number: string;
    cashier: string;
    payment_method: string;
    total: string;
    completed_at: string;
    status_label: string;
};
type LowStock = {
    id: number;
    product: string;
    sku: string;
    quantity: number;
    unit: string;
    minimum_stock: number;
};
type OpenShift = {
    id: number;
    cashier_name: string;
    pos_machine_name: string;
    opened_at_formatted: string;
    opened_at_short: string;
    sale_count: number;
    opening_balance_formatted: string;
    cash_in_total_formatted: string;
    cash_out_total_formatted: string;
    net_sales_formatted: string;
    expected_balance_formatted: string;
};

const props = defineProps<{
    summary: Summary;
    recentSales: RecentSale[];
    lowStock: LowStock[];
    openShifts: OpenShift[];
    shiftSales: RecentSale[];
}>();
const page = usePage();
const firstName = computed(
    () => String(page.props.auth.user?.name ?? 'Pengguna').split(' ')[0],
);
const canUsePos = computed(() =>
    page.props.auth.permissions.includes('pos.use'),
);
const canSuperviseShifts = computed(() =>
    page.props.auth.permissions.includes('shifts.supervise'),
);
const canManageInventory = computed(() =>
    page.props.auth.permissions.includes('inventory.manage'),
);
const liveShift = computed(() => props.openShifts[0] ?? null);
const stopDialogOpen = ref(false);
const liveSales = computed(() =>
    canSuperviseShifts.value ? props.shiftSales : props.recentSales,
);
const stats = computed(() => [
    {
        label: 'Penjualan bersih',
        value: props.summary.net_sales,
        note: 'Setelah retur hari ini',
        icon: Banknote,
    },
    {
        label: 'Transaksi',
        value: String(props.summary.transaction_count),
        note: 'Tidak termasuk pembatalan',
        icon: ReceiptText,
    },
    {
        label: 'Rata-rata transaksi',
        value: props.summary.average_sale,
        note: 'Nilai bersih hari ini',
        icon: TrendingUp,
    },
    {
        label: 'Stok perlu perhatian',
        value: String(props.summary.low_stock_count),
        note: `Dari ${props.summary.product_count} produk aktif`,
        icon: Boxes,
    },
]);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});
</script>

<template>
    <Head title="Dashboard" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <p class="text-muted-foreground text-sm">
                    Hari ini di Toko Utama
                </p>
                <h1 class="app-page-title mt-1">
                    Selamat datang, {{ firstName }}.
                </h1>
                <p class="text-muted-foreground mt-2">
                    Ringkasan toko dari transaksi dan stok yang tercatat.
                </p>
            </div>
            <Button v-if="canUsePos" as-child>
                <Link href="/pos"
                    ><ShoppingCart class="size-4" /> Buka kasir</Link
                >
            </Button>
        </header>

        <section v-if="canSuperviseShifts" class="app-card overflow-hidden">
            <div
                class="app-card-header flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-3">
                    <div
                        class="bg-accent text-primary mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-lg"
                    >
                        <CheckCircle2 v-if="liveShift" class="size-5" />
                        <Clock3 v-else class="size-5" />
                    </div>
                    <div>
                        <h2 class="font-semibold">
                            {{
                                liveShift
                                    ? 'Shift aktif'
                                    : 'Tidak ada Shift aktif'
                            }}
                        </h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            <template v-if="liveShift">
                                {{ liveShift.cashier_name }} ·
                                {{ liveShift.pos_machine_name }} · mulai
                                {{ liveShift.opened_at_short }}
                            </template>
                            <template v-else>
                                Kasir belum membuka Shift.
                            </template>
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="liveShift"
                        variant="outline"
                        size="sm"
                        class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                        @click="stopDialogOpen = true"
                    >
                        Hentikan Shift
                    </Button>
                    <Button as-child variant="outline" size="sm">
                        <Link href="/shifts"
                            >Laporan Shift <ArrowRight class="size-4"
                        /></Link>
                    </Button>
                </div>
            </div>
            <div
                v-if="liveShift"
                class="grid gap-px border-t sm:grid-cols-2 xl:grid-cols-4"
            >
                <div
                    v-for="item in [
                        {
                            label: 'Saldo awal',
                            value: liveShift.opening_balance_formatted,
                        },
                        {
                            label: 'Penjualan Shift',
                            value: liveShift.net_sales_formatted,
                        },
                        {
                            label: 'Kas masuk / keluar',
                            value: `${liveShift.cash_in_total_formatted} / ${liveShift.cash_out_total_formatted}`,
                        },
                        {
                            label: 'Kas sistem',
                            value: liveShift.expected_balance_formatted,
                        },
                    ]"
                    :key="item.label"
                    class="bg-card px-5 py-4"
                >
                    <p class="text-muted-foreground text-xs font-medium">
                        {{ item.label }}
                    </p>
                    <p class="mt-2 text-lg font-semibold tracking-tight">
                        {{ item.value }}
                    </p>
                </div>
            </div>
            <div
                v-if="openShifts.length > 1"
                class="text-muted-foreground border-t px-5 py-3 text-sm"
            >
                {{ openShifts.length }} Shift sedang berjalan.
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article
                v-for="stat in stats"
                :key="stat.label"
                class="bg-card rounded-xl border p-5"
            >
                <div class="flex items-center justify-between">
                    <p class="text-muted-foreground text-sm font-medium">
                        {{ stat.label }}
                    </p>
                    <component :is="stat.icon" class="text-primary size-4" />
                </div>
                <p class="mt-5 text-2xl font-semibold tracking-tight">
                    {{ stat.value }}
                </p>
                <p class="text-muted-foreground mt-1 text-xs">
                    {{ stat.note }}
                </p>
            </article>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1.35fr_0.85fr]">
            <article class="app-card overflow-hidden">
                <div
                    class="app-card-header flex items-center justify-between gap-4"
                >
                    <div>
                        <h2 class="font-semibold">
                            {{
                                canSuperviseShifts && liveShift
                                    ? 'Transaksi Shift'
                                    : 'Transaksi terbaru hari ini'
                            }}
                        </h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            {{
                                canSuperviseShifts && liveShift
                                    ? `${liveShift.sale_count} transaksi pada Shift berjalan.`
                                    : 'Enam pembayaran terakhir yang masih diperhitungkan.'
                            }}
                        </p>
                    </div>
                    <Link
                        :href="
                            canSuperviseShifts && liveShift
                                ? '/shifts'
                                : '/sales'
                        "
                        class="text-primary text-sm font-semibold"
                    >
                        Lihat semua
                    </Link>
                </div>
                <div v-if="liveSales.length" class="divide-y">
                    <Link
                        v-for="sale in liveSales"
                        :key="sale.id"
                        :href="`/sales/${sale.id}`"
                        class="hover:bg-muted/40 flex items-center gap-4 px-5 py-4 focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset"
                    >
                        <div
                            class="bg-accent text-primary flex size-9 shrink-0 items-center justify-center rounded-lg"
                        >
                            <ReceiptText class="size-4" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ sale.invoice_number }}
                            </p>
                            <p
                                class="text-muted-foreground mt-1 truncate text-xs"
                            >
                                {{ sale.completed_at }} · {{ sale.cashier }} ·
                                {{ sale.payment_method }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold">
                                {{ sale.total }}
                            </p>
                            <p class="text-muted-foreground mt-1 text-xs">
                                {{ sale.status_label }}
                            </p>
                        </div>
                    </Link>
                </div>
                <div
                    v-else
                    class="flex min-h-56 flex-col items-center justify-center p-6 text-center"
                >
                    <ReceiptText class="text-muted-foreground size-7" />
                    <h3 class="mt-3 font-semibold">
                        {{
                            canSuperviseShifts && liveShift
                                ? 'Belum ada transaksi Shift'
                                : 'Belum ada transaksi hari ini'
                        }}
                    </h3>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Transaksi muncul setelah pembayaran selesai.
                    </p>
                </div>
            </article>

            <article class="app-card overflow-hidden">
                <div
                    class="app-card-header flex items-center justify-between gap-4"
                >
                    <div>
                        <h2 class="font-semibold">Stok perlu perhatian</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Sudah menyentuh batas minimum.
                        </p>
                    </div>
                    <Link
                        v-if="canManageInventory"
                        href="/inventory"
                        class="text-primary text-sm font-semibold"
                    >
                        Periksa stok
                    </Link>
                </div>
                <div v-if="lowStock.length" class="divide-y">
                    <div
                        v-for="item in lowStock"
                        :key="item.id"
                        class="flex items-center gap-3 px-5 py-4"
                    >
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-700"
                        >
                            <Boxes class="size-4" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ item.product }}
                            </p>
                            <p class="text-muted-foreground mt-1 text-xs">
                                {{ item.sku }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-amber-700">
                                {{ item.quantity }} {{ item.unit }}
                            </p>
                            <p class="text-muted-foreground mt-1 text-xs">
                                minimum {{ item.minimum_stock }}
                            </p>
                        </div>
                    </div>
                </div>
                <div
                    v-else
                    class="flex min-h-56 flex-col items-center justify-center p-6 text-center"
                >
                    <PackageCheck class="text-primary size-7" />
                    <h3 class="mt-3 font-semibold">Stok dalam batas aman</h3>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Tidak ada produk aktif di bawah batas minimum.
                    </p>
                </div>
            </article>
        </section>
    </main>
    <ShiftForceStopDialog
        v-model:open="stopDialogOpen"
        :shift-id="liveShift?.id ?? null"
        :cashier-name="liveShift?.cashier_name"
        :machine-name="liveShift?.pos_machine_name"
    />
</template>
