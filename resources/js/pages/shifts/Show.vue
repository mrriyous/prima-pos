<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Banknote, ReceiptText } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ShiftForceStopDialog from '@/components/modal/Shift/ShiftForceStopDialog.vue';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

type Shift = {
    id: number;
    status: string;
    status_label: string;
    cashier_name: string;
    pos_machine_name: string;
    opened_at_formatted: string;
    closed_at_formatted: string | null;
    sale_count: number;
    opening_balance_formatted: string;
    cash_in_total_formatted: string;
    cash_out_total_formatted: string;
    net_sales_formatted: string;
    expected_balance_formatted: string;
    closing_counted_balance_formatted: string | null;
    difference_formatted: string | null;
    payment_totals: Array<{
        code: string;
        name: string;
        sale_count: number;
        total_formatted: string;
        affects_cash_drawer: boolean;
    }>;
};
type SaleRow = {
    id: number;
    invoice_number: string;
    cashier: string;
    payment_method: string;
    total: string;
    completed_at_full: string;
    status_label: string;
};
type MovementRow = {
    id: number;
    type: string;
    type_label: string;
    reason: string;
    amount_formatted: string;
    occurred_at_formatted: string;
};

const props = defineProps<{
    shift: Shift;
    z_report: { report_number: string; receipt_text: string } | null;
    sales: SaleRow[];
    movements: MovementRow[];
}>();
const stopDialogOpen = ref(false);

const page = usePage();
const activeTab = ref(
    new URLSearchParams(page.url.split('?')[1]).get('tab') === 'cash'
        ? 'cash'
        : 'sales',
);

watch(activeTab, (tab) => {
    const [path, query] = page.url.split('?');
    const params = new URLSearchParams(query);
    if (tab === 'sales') params.delete('tab');
    else params.set('tab', tab);
    const search = params.toString();

    router.replace({
        url: search ? `${path}?${search}` : path,
        preserveState: true,
        preserveScroll: true,
    });
});

const details = computed(() => [
    { label: 'Kasir', value: props.shift.cashier_name },
    { label: 'Mesin POS', value: props.shift.pos_machine_name },
    { label: 'Dibuka', value: props.shift.opened_at_formatted },
    { label: 'Ditutup', value: props.shift.closed_at_formatted ?? '—' },
]);

const figures = computed(() => [
    { label: 'Saldo awal', value: props.shift.opening_balance_formatted },
    { label: 'Penjualan', value: props.shift.net_sales_formatted },
    { label: 'Kas masuk', value: props.shift.cash_in_total_formatted },
    { label: 'Kas keluar', value: props.shift.cash_out_total_formatted },
    { label: 'Kas sistem', value: props.shift.expected_balance_formatted },
    ...(props.shift.closing_counted_balance_formatted
        ? [
              {
                  label: 'Hitung tutup',
                  value: props.shift.closing_counted_balance_formatted,
              },
              { label: 'Selisih', value: props.shift.difference_formatted },
          ]
        : []),
]);

defineOptions({
    layout: (pageProps: { shift: Shift }) => ({
        breadcrumbs: [
            { title: 'Riwayat Shift', href: '/shifts' },
            { title: pageProps.shift.cashier_name },
        ],
    }),
});
</script>

<template>
    <Head title="Detail Shift" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="app-page-title">Detail Shift</h1>
                    <span
                        class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                        :class="
                            shift.status === 'open'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                : 'bg-muted text-muted-foreground'
                        "
                        >{{ shift.status_label }}</span
                    >
                </div>
                <p class="text-muted-foreground mt-2">
                    Saldo kas, metode bayar, transaksi, serta kas masuk dan
                    keluar selama Shift ini.
                </p>
            </div>
            <Button
                v-if="shift.status === 'open'"
                variant="outline"
                class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                @click="stopDialogOpen = true"
            >
                Hentikan Shift
            </Button>
        </header>

        <div
            class="grid items-start gap-6"
            :class="z_report ? 'xl:grid-cols-[minmax(0,1fr)_24rem]' : ''"
        >
            <div class="min-w-0 space-y-6">
                <section class="app-card overflow-hidden">
                    <dl
                        class="app-card-header grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <div v-for="item in details" :key="item.label">
                            <dt
                                class="text-muted-foreground text-xs font-medium"
                            >
                                {{ item.label }}
                            </dt>
                            <dd class="mt-1 font-semibold">{{ item.value }}</dd>
                        </div>
                    </dl>
                    <div
                        class="grid gap-px border-t sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <div
                            v-for="item in figures"
                            :key="item.label"
                            class="px-5 py-4"
                        >
                            <p
                                class="text-muted-foreground text-xs font-medium"
                            >
                                {{ item.label }}
                            </p>
                            <p class="mt-2 text-lg font-semibold tabular-nums">
                                {{ item.value }}
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="shift.payment_totals.length"
                        class="border-t px-5 py-4"
                    >
                        <p class="text-sm font-medium">
                            Penyelesaian metode bayar
                        </p>
                        <div
                            class="mt-3 grid gap-3 sm:grid-cols-2 2xl:grid-cols-3"
                        >
                            <div
                                v-for="method in shift.payment_totals"
                                :key="method.code"
                                class="rounded-xl border px-4 py-3"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <p
                                        class="text-muted-foreground text-xs font-medium"
                                    >
                                        {{ method.name }}
                                    </p>
                                    <span
                                        v-if="method.affects_cash_drawer"
                                        class="bg-muted text-muted-foreground rounded-md px-2 py-0.5 text-xs font-medium"
                                        >Kas</span
                                    >
                                </div>
                                <p
                                    class="mt-1 text-lg font-semibold tabular-nums"
                                >
                                    {{ method.total_formatted }}
                                </p>
                                <p class="text-muted-foreground mt-1 text-xs">
                                    {{ method.sale_count }} transaksi
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <Tabs
                    v-model="activeTab"
                    as="section"
                    class="app-card gap-0 overflow-hidden"
                >
                    <TabsList aria-label="Riwayat Shift" class="px-3">
                        <TabsTrigger value="sales">
                            <ReceiptText />Transaksi
                            <span
                                class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                                >{{ shift.sale_count }}</span
                            >
                        </TabsTrigger>
                        <TabsTrigger value="cash">
                            <Banknote />Kas Masuk & Keluar
                            <span
                                class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                                >{{ movements.length }}</span
                            >
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="sales">
                        <div v-if="sales.length" class="divide-y">
                            <Link
                                v-for="sale in sales"
                                :key="sale.id"
                                :href="`/sales/${sale.invoice_number}`"
                                class="hover:bg-muted/40 flex items-center gap-4 px-5 py-4"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold">
                                        {{ sale.invoice_number }}
                                    </p>
                                    <p
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ sale.completed_at_full }} ·
                                        {{ sale.cashier }} ·
                                        {{ sale.payment_method }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-semibold">
                                        {{ sale.total }}
                                    </p>
                                    <p
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ sale.status_label }}
                                    </p>
                                </div>
                            </Link>
                            <p
                                v-if="sales.length < shift.sale_count"
                                class="text-muted-foreground px-5 py-3 text-xs"
                            >
                                Hanya transaksi terbaru yang ditampilkan.
                            </p>
                        </div>
                        <div
                            v-else
                            class="text-muted-foreground flex min-h-40 items-center justify-center p-6 text-sm"
                        >
                            Belum ada transaksi pada Shift ini.
                        </div>
                    </TabsContent>

                    <TabsContent value="cash">
                        <div v-if="movements.length" class="divide-y">
                            <div
                                v-for="movement in movements"
                                :key="movement.id"
                                class="flex items-center gap-4 px-5 py-4"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold">
                                        {{ movement.reason }}
                                    </p>
                                    <p
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ movement.occurred_at_formatted }}
                                    </p>
                                </div>
                                <div
                                    class="flex flex-col items-end gap-1.5"
                                >
                                    <p
                                        class="text-sm font-semibold"
                                        :class="
                                            movement.type === 'cash_out'
                                                ? 'text-destructive'
                                                : ''
                                        "
                                    >
                                        {{ movement.amount_formatted }}
                                    </p>
                                    <span
                                        class="rounded-full border px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="
                                            movement.type === 'cash_in'
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                : 'border-red-200 bg-red-50 text-red-700'
                                        "
                                        >{{ movement.type_label }}</span
                                    >
                                </div>
                            </div>
                        </div>
                        <div
                            v-else
                            class="text-muted-foreground flex min-h-40 items-center justify-center p-6 text-sm"
                        >
                            Belum ada kas masuk atau keluar pada Shift ini.
                        </div>
                    </TabsContent>
                </Tabs>
            </div>

            <aside
                v-if="z_report"
                class="app-card min-w-0 overflow-hidden xl:sticky xl:top-20"
                aria-label="Z-Report"
            >
                <div class="app-card-header">
                    <h2 class="font-semibold">
                        Z-Report {{ z_report.report_number }}
                    </h2>
                </div>
                <div
                    class="bg-muted/30 max-h-[36rem] overflow-auto p-4 xl:max-h-[calc(100vh-10rem)]"
                >
                    <div
                        class="mx-auto w-max min-w-full rounded-lg border bg-white px-4 py-5"
                    >
                        <pre
                            class="font-mono text-xs leading-relaxed whitespace-pre"
                            >{{ z_report.receipt_text }}</pre>
                    </div>
                </div>
            </aside>
        </div>
    </main>
    <ShiftForceStopDialog
        v-model:open="stopDialogOpen"
        :shift-id="shift.id"
        :cashier-name="shift.cashier_name"
        :machine-name="shift.pos_machine_name"
    />
</template>
