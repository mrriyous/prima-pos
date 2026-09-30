<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ReceiptText, WalletCards } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import ShiftForceStopDialog from '@/components/modal/Shift/ShiftForceStopDialog.vue';
import { DatePicker } from '@/components/ui/date-picker';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type ShiftRow = {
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
        total: number;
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
    completed_at: string;
    completed_at_full: string;
    status_label: string;
};

const props = defineProps<{
    z_report: { report_number: string; receipt_text: string } | null;
    date: string;
    shifts: ShiftRow[];
    selected_shift_id: number | null;
    sales: SaleRow[];
    filters: { date: string; shift: number | null };
}>();
const filters = reactive({
    date: props.filters.date,
});
const selected = computed(
    () =>
        props.shifts.find((shift) => shift.id === props.selected_shift_id) ??
        null,
);
const stopDialogOpen = ref(false);

function applyDate(value: string) {
    if (!value || value === props.filters.date) {
        return;
    }
    router.get(
        '/shifts',
        { date: value },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function selectShift(id: number) {
    router.get(
        '/shifts',
        { date: filters.date, shift: id },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Riwayat Shift', href: '/shifts' }] },
});
</script>

<template>
    <Head title="Riwayat Shift" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Riwayat Shift</h1>
                <p class="text-muted-foreground mt-2">
                    Pantau Shift aktif, saldo kas, dan transaksi per tanggal.
                </p>
            </div>
            <div class="w-full sm:w-64">
                <Label class="mb-2 block">Tanggal</Label>
                <DatePicker
                    v-model="filters.date"
                    @update:model-value="applyDate"
                />
            </div>
        </header>

        <section v-if="selected" class="app-card overflow-hidden">
            <div
                class="app-card-header flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div>
                    <h2 class="font-semibold">
                        {{ selected.cashier_name }} ·
                        {{ selected.pos_machine_name }}
                    </h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ selected.status_label }} · dibuka
                        {{ selected.opened_at_formatted }}
                        <template v-if="selected.closed_at_formatted">
                            · ditutup {{ selected.closed_at_formatted }}
                        </template>
                    </p>
                </div>
                <Button
                    v-if="selected.status === 'open'"
                    variant="outline"
                    size="sm"
                    class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                    @click="stopDialogOpen = true"
                >
                    Hentikan Shift
                </Button>
            </div>
            <div class="grid gap-px border-t sm:grid-cols-2 xl:grid-cols-4">
                <div
                    v-for="item in [
                        {
                            label: 'Saldo awal',
                            value: selected.opening_balance_formatted,
                        },
                        {
                            label: 'Penjualan',
                            value: selected.net_sales_formatted,
                        },
                        {
                            label: 'Kas masuk / keluar',
                            value: `${selected.cash_in_total_formatted} / ${selected.cash_out_total_formatted}`,
                        },
                        {
                            label: 'Kas sistem',
                            value: selected.expected_balance_formatted,
                        },
                    ]"
                    :key="item.label"
                    class="px-5 py-4"
                >
                    <p class="text-muted-foreground text-xs font-medium">
                        {{ item.label }}
                    </p>
                    <p class="mt-2 text-lg font-semibold">{{ item.value }}</p>
                </div>
            </div>
            <div
                v-if="selected.closing_counted_balance_formatted"
                class="text-muted-foreground border-t px-5 py-3 text-sm"
            >
                Hitung tutup
                {{ selected.closing_counted_balance_formatted }} · selisih
                {{ selected.difference_formatted }}
            </div>
            <div
                v-if="selected.payment_totals?.length"
                class="border-t px-5 py-4"
            >
                <p class="text-sm font-medium">Penyelesaian metode bayar</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <div
                        v-for="method in selected.payment_totals"
                        :key="method.code"
                        class="rounded-xl border px-4 py-3"
                    >
                        <p class="text-muted-foreground text-xs font-medium">
                            {{ method.name }}
                            <span v-if="method.affects_cash_drawer">
                                · kas
                            </span>
                        </p>
                        <p class="mt-1 text-lg font-semibold tabular-nums">
                            {{ method.total_formatted }}
                        </p>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ method.sale_count }} transaksi
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section v-if="z_report" class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Z-Report {{ z_report.report_number }}</h2>
            </div>
            <div class="app-card-body overflow-x-auto">
                <pre class="text-sm leading-relaxed">{{ z_report.receipt_text }}</pre>
            </div>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header flex items-center justify-between">
                <div>
                    <h2 class="font-semibold">Daftar Shift</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ shifts.length }} Shift pada tanggal ini
                    </p>
                </div>
                <WalletCards class="text-primary size-5" />
            </div>
            <div v-if="shifts.length" class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-sm">
                    <thead class="bg-muted/40 text-muted-foreground text-left">
                        <tr>
                            <th class="px-5 py-3 font-medium">Kasir</th>
                            <th class="px-5 py-3 font-medium">Mesin</th>
                            <th class="px-5 py-3 font-medium">Dibuka</th>
                            <th class="px-5 py-3 font-medium">Ditutup</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium">Transaksi</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Kas sistem
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="shift in shifts"
                            :key="shift.id"
                            class="hover:bg-muted/40 cursor-pointer"
                            :class="{
                                'bg-accent/40': shift.id === selected_shift_id,
                            }"
                            @click="selectShift(shift.id)"
                        >
                            <td class="px-5 py-3 font-medium">
                                {{ shift.cashier_name }}
                            </td>
                            <td class="px-5 py-3">
                                {{ shift.pos_machine_name }}
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                {{ shift.opened_at_formatted }}
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                {{ shift.closed_at_formatted ?? '—' }}
                            </td>
                            <td class="px-5 py-3">{{ shift.status_label }}</td>
                            <td class="px-5 py-3">{{ shift.sale_count }}</td>
                            <td class="px-5 py-3 text-right font-semibold">
                                {{ shift.expected_balance_formatted }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-else
                class="text-muted-foreground flex min-h-40 items-center justify-center p-6 text-sm"
            >
                Tidak ada Shift pada tanggal ini.
            </div>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header flex items-center justify-between">
                <div>
                    <h2 class="font-semibold">Transaksi Shift</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ sales.length }} transaksi ditampilkan
                    </p>
                </div>
                <ReceiptText class="text-primary size-5" />
            </div>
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
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ sale.completed_at_full }} · {{ sale.cashier }} ·
                            {{ sale.payment_method }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm font-semibold">{{ sale.total }}</p>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ sale.status_label }}
                        </p>
                    </div>
                </Link>
            </div>
            <div
                v-else
                class="text-muted-foreground flex min-h-40 items-center justify-center p-6 text-sm"
            >
                Belum ada transaksi pada Shift ini.
            </div>
        </section>
    </main>
    <ShiftForceStopDialog
        v-model:open="stopDialogOpen"
        :shift-id="selected?.id ?? null"
        :cashier-name="selected?.cashier_name"
        :machine-name="selected?.pos_machine_name"
    />
</template>
