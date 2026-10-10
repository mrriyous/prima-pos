<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';

type RefundItem = {
    id: number;
    product_name: string;
    product_sku: string | null;
    barcode: string | null;
    unit: string | null;
    quantity: number;
    unit_refund_amount_formatted: string;
    refund_amount_formatted: string;
    disposition: string;
    disposition_label: string;
    reason: string;
    reason_label: string;
    notes: string | null;
};
type Refund = {
    id: number;
    receipt_number: string;
    original_invoice_number: string;
    sale_url: string;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    processed_at: string;
    local_date_formatted: string | null;
    local_time_formatted: string | null;
    location: string | null;
    location_code: string | null;
    cashier: string;
    cashier_username: string | null;
    pos_machine: string | null;
    pos_machine_code: string | null;
    approval_method_label: string;
    notes: string | null;
    refund_method_label: string;
    reference_number: string | null;
    payment_status_label: string;
    total_amount_formatted: string;
    items: RefundItem[];
};

const props = defineProps<{ refund: Refund }>();

function formatQuantity(value: number): string {
    return Number.isInteger(value)
        ? String(value)
        : String(value).replace('.', ',');
}

function printRefund(): void {
    window.print();
}

defineOptions({
    layout: (pageProps: { refund: Refund }) => ({
        breadcrumbs: [
            { title: 'Riwayat Refund', href: '/returns' },
            { title: pageProps.refund.receipt_number },
        ],
    }),
});
</script>

<template>
    <Head :title="refund.receipt_number" />
    <main class="app-page">
        <header
            class="print-hidden app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="app-page-title">{{ refund.receipt_number }}</h1>
                    <span
                        class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"
                    >
                        {{ refund.status_label }}
                    </span>
                </div>
                <p class="text-muted-foreground mt-2">
                    {{ refund.processed_at }}
                </p>
            </div>
            <Button @click="printRefund"
                ><Printer class="size-4" />Cetak refund</Button
            >
        </header>

        <section class="app-card divide-y overflow-hidden">
            <div
                class="app-card-body grid gap-x-8 gap-y-5 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                <div>
                    <p class="text-muted-foreground">Transaksi asal</p>
                    <Link
                        :href="refund.sale_url"
                        class="text-primary mt-1 block font-semibold hover:underline"
                    >
                        {{ refund.original_invoice_number }}
                    </Link>
                </div>
                <div>
                    <p class="text-muted-foreground">Jenis</p>
                    <p class="mt-1 font-medium">{{ refund.type_label }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Lokasi</p>
                    <p class="mt-1 font-medium">{{ refund.location ?? '—' }}</p>
                    <p class="text-muted-foreground text-xs">
                        {{ refund.location_code }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Mesin POS</p>
                    <p class="mt-1 font-medium">
                        {{ refund.pos_machine ?? '—' }}
                    </p>
                    <p class="text-muted-foreground text-xs">
                        {{ refund.pos_machine_code }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Kasir</p>
                    <p class="mt-1 font-medium">{{ refund.cashier }}</p>
                    <p class="text-muted-foreground text-xs">
                        {{ refund.cashier_username }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Persetujuan</p>
                    <p class="mt-1 font-medium">
                        {{ refund.approval_method_label }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Metode refund</p>
                    <p class="mt-1 font-medium">
                        {{ refund.refund_method_label }}
                    </p>
                    <p
                        v-if="refund.reference_number"
                        class="text-muted-foreground text-xs break-all"
                    >
                        Ref. {{ refund.reference_number }}
                    </p>
                </div>
                <div>
                    <p class="text-muted-foreground">Total refund</p>
                    <p class="mt-1 text-lg font-bold">
                        {{ refund.total_amount_formatted }}
                    </p>
                </div>
                <div v-if="refund.notes" class="sm:col-span-2 lg:col-span-4">
                    <p class="text-muted-foreground">Catatan refund</p>
                    <p class="mt-1 whitespace-pre-wrap">{{ refund.notes }}</p>
                </div>
            </div>

            <div>
                <div class="px-5 pt-5 pb-4">
                    <h2 class="font-semibold">Barang yang direfund</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Kondisi dan alasan dicatat per baris.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-210 text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-5 py-2.5 text-left">Produk</th>
                                <th class="px-4 py-2.5 text-right">Jumlah</th>
                                <th class="px-4 py-2.5 text-right">
                                    Harga refund
                                </th>
                                <th class="px-4 py-2.5 text-left">Kondisi</th>
                                <th class="px-4 py-2.5 text-left">Alasan</th>
                                <th class="px-5 py-2.5 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in refund.items"
                                :key="item.id"
                                class="border-t align-top"
                            >
                                <td class="px-5 py-3">
                                    <p class="font-semibold">
                                        {{ item.product_name }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{
                                            item.product_sku ??
                                            item.barcode ??
                                            '—'
                                        }}
                                    </p>
                                    <p
                                        v-if="item.notes"
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ item.notes }}
                                    </p>
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap"
                                >
                                    {{ formatQuantity(item.quantity) }}
                                    {{ item.unit || 'pcs' }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap"
                                >
                                    {{ item.unit_refund_amount_formatted }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ item.disposition_label }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ item.reason_label }}
                                </td>
                                <td
                                    class="px-5 py-3 text-right font-semibold whitespace-nowrap"
                                >
                                    {{ item.refund_amount_formatted }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    class="ml-auto flex max-w-sm justify-between border-t px-5 py-4 font-semibold"
                >
                    <span>Total refund</span>
                    <span>{{ refund.total_amount_formatted }}</span>
                </div>
            </div>
        </section>
    </main>
</template>
