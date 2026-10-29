<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, History, PackageCheck, Printer, RotateCcw } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import ReceiptPaper from '@/components/receipt/ReceiptPaper.vue';
import { notifySuccess } from '@/lib/notify';
import { printerErrorMessage } from '@/lib/printer/connection';
import { printerChars } from '@/lib/printer/paper';
import {
    isPrinterPaired,
    loadPrinterPreferences,
} from '@/lib/printer/preferences';
import { printReceiptLines } from '@/lib/printer/print';
import { saleReceiptLines, textReceiptLines } from '@/lib/printer/receipt';
import type { ReceiptLayout, ReceiptSale } from '@/lib/printer/types';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type ReturnDisposition = 'sellable' | 'damaged' | 'expired' | 'not_received';
type ReturnReason =
    | 'damaged'
    | 'expired'
    | 'wrong_item'
    | 'customer_request'
    | 'other';
type Item = {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    unit: string | null;
    unit_abbreviation: string | null;
    quantity: number;
    quantity_label: string;
    returnable_quantity: number;
    returnable_quantity_label: string;
    unit_price: number;
    unit_price_formatted: string;
    price_type: 'retail' | 'wholesale';
    price_type_label: string;
    subtotal: number;
    subtotal_formatted: string;
    discount: number;
    discount_formatted: string;
    discount_percentage_label: string | null;
    effective_discount_percentage_label: string | null;
    discount_reason: string | null;
    total: number;
    total_formatted: string;
    receipt_discount: number;
    receipt_discount_formatted: string;
    net_total: number;
    net_total_formatted: string;
};
type Payment = {
    id: number;
    method: string;
    amount_formatted: string;
    amount_received_formatted: string;
    change_amount: number;
    change_amount_formatted: string;
    reference: string | null;
    fields: Array<{ key: string; label: string; value: string }>;
};
type SaleReturn = {
    id: number;
    receipt_number: string;
    url: string;
    type: 'return' | 'void';
    type_label: string;
    amount_formatted: string;
    reason: string;
    processed_at: string;
    processor: string;
    items_summary: string;
};
type Sale = {
    id: number;
    invoice_number: string;
    completed_at: string;
    stored_receipt: string | null;
    receipt_date: string;
    receipt_time: string;
    cashier: string;
    cashier_username: string | null;
    location: string | null;
    location_code: string | null;
    pos_machine: string;
    pos_machine_code: string;
    shift: {
        status_label: string;
        opened_at: string;
        closed_at: string | null;
        report_url: string | null;
    };
    items_count_label: string;
    payments: Payment[];
    payment_method: string;
    payment_method_value: string;
    payment_reference: string | null;
    payment_fields?: Array<{ key: string; label: string; value: string }>;
    status: string;
    status_label: string;
    status_badge_class: string;
    subtotal: number;
    subtotal_formatted: string;
    discount: number;
    discount_formatted: string;
    item_discount: number;
    item_discount_formatted: string;
    receipt_discount: number;
    receipt_discount_formatted: string;
    receipt_discount_percentage_label: string | null;
    discount_reason: string | null;
    total: number;
    total_formatted: string;
    amount_paid_formatted: string;
    change_amount_formatted: string;
    refundable_amount_formatted: string;
    can_return: boolean;
    can_void: boolean;
    items: Item[];
    returns: SaleReturn[];
};

const props = defineProps<{
    sale: Sale;
    receipt: ReceiptLayout;
    dispositionOptions: Array<{ value: ReturnDisposition; label: string }>;
}>();
const returnDialogOpen = ref(false);
const voidDialogOpen = ref(false);
const processing = ref(false);
const returnReason = ref('');
const voidReason = ref('');
const errors = ref<Record<string, string>>({});
const quantities = reactive<Record<number, number>>(
    Object.fromEntries(props.sale.items.map((item) => [item.id, 0])),
);
const dispositions = reactive<Record<number, ReturnDisposition>>(
    Object.fromEntries(
        props.sale.items.map((item) => [item.id, 'sellable' as const]),
    ),
);
const returnReasons = reactive<Record<number, ReturnReason>>(
    Object.fromEntries(
        props.sale.items.map((item) => [item.id, 'customer_request' as const]),
    ),
);
const returnNotes = reactive<Record<number, string>>(
    Object.fromEntries(props.sale.items.map((item) => [item.id, ''])),
);
const returnReasonOptions = [
    { value: 'damaged', label: 'Rusak' },
    { value: 'expired', label: 'Kedaluwarsa' },
    { value: 'wrong_item', label: 'Salah barang' },
    { value: 'customer_request', label: 'Permintaan pelanggan' },
    { value: 'other', label: 'Lainnya' },
];
const selectedReturnCount = computed(() =>
    props.sale.items.reduce(
        (total, item) => total + Math.max(0, Number(quantities[item.id] || 0)),
        0,
    ),
);

const paperWidth = loadPrinterPreferences().paperWidth;
const receiptSale = computed((): ReceiptSale => ({
    invoice_number: props.sale.invoice_number,
    completed_date: props.sale.receipt_date,
    completed_time: props.sale.receipt_time,
    cashier: props.sale.cashier,
    status_label:
        props.sale.status === 'completed' ? null : props.sale.status_label,
    payment_method_label: props.sale.payment_method,
    payment_reference: props.sale.payment_reference,
    payment_fields: props.sale.payment_fields,
    subtotal_formatted: props.sale.subtotal_formatted,
    receipt_discount: props.sale.receipt_discount,
    receipt_discount_formatted: props.sale.receipt_discount_formatted,
    receipt_discount_percentage_label:
        props.sale.receipt_discount_percentage_label,
    total_formatted: props.sale.total_formatted,
    amount_paid_formatted: props.sale.amount_paid_formatted,
    change_amount_formatted: props.sale.change_amount_formatted,
    items: props.sale.items.map((item) => ({
        name: item.name,
        unit_price_formatted: item.unit_price_formatted,
        quantity: item.quantity,
        unit: item.unit_abbreviation ?? item.unit,
        subtotal_formatted: item.subtotal_formatted,
        discount: item.discount,
        discount_formatted: item.discount_formatted,
        discount_percentage_label: item.discount_percentage_label,
    })),
}));
const generatedReceiptLines = computed(() =>
    saleReceiptLines(receiptSale.value, props.receipt, paperWidth),
);
const storedReceiptLines = computed(() => {
    if (props.sale.stored_receipt === null) return null;
    const lines = textReceiptLines(props.sale.stored_receipt);
    const status = receiptSale.value.status_label;

    return status
        ? [{ text: status.toUpperCase(), center: true, bold: true }, ...lines]
        : lines;
});
const storedReceiptChars = computed(() =>
    Math.max(
        1,
        ...(storedReceiptLines.value ?? []).map((line) => line.text.length),
    ),
);

function updateDisposition(itemId: number, disposition: string): void {
    dispositions[itemId] = disposition as ReturnDisposition;
}

defineOptions({
    layout: (pageProps: { sale: Sale }) => ({
        breadcrumbs: [
            { title: 'Riwayat Transaksi', href: '/sales' },
            { title: pageProps.sale.invoice_number },
        ],
    }),
});

async function printReceipt(): Promise<void> {
    if (!storedReceiptLines.value) return;
    if (!isPrinterPaired()) {
        window.print();
        return;
    }

    try {
        await printReceiptLines(
            storedReceiptChars.value <= printerChars(paperWidth)
                ? storedReceiptLines.value
                : generatedReceiptLines.value,
        );
        notifySuccess('Struk dikirim ke printer.');
    } catch (error) {
        toast.error(
            printerErrorMessage(
                error,
                'Printer Bluetooth belum merespons. Mencetak lewat browser.',
            ),
        );
        window.print();
    }
}

function submitReturn(): void {
    const items = props.sale.items
        .filter((item) => Number(quantities[item.id] || 0) > 0)
        .map((item) => ({
            sale_item_id: item.id,
            quantity: Number(quantities[item.id]),
            disposition: dispositions[item.id],
            reason: returnReasons[item.id],
            notes: returnNotes[item.id] || null,
        }));
    if (!items.length) {
        errors.value = { items: 'Pilih setidaknya satu barang.' };
        return;
    }

    processing.value = true;
    errors.value = {};
    router.post(
        `/sales/${props.sale.invoice_number}/returns`,
        { notes: returnReason.value, items },
        {
            preserveScroll: true,
            onSuccess: () => {
                returnDialogOpen.value = false;
                notifySuccess('Pengembalian berhasil diproses.');
            },
            onError: (responseErrors) => {
                errors.value = responseErrors;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}

function submitVoid(): void {
    processing.value = true;
    errors.value = {};
    router.post(
        `/sales/${props.sale.invoice_number}/void`,
        { reason: voidReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                voidDialogOpen.value = false;
                notifySuccess('Transaksi berhasil dibatalkan.');
            },
            onError: (responseErrors) => {
                errors.value = responseErrors;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="sale.invoice_number" />
    <main class="app-page">
        <header
            class="print-hidden app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">{{ sale.invoice_number }}</h1>
                <p class="text-muted-foreground mt-2">
                    {{ sale.completed_at }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="sale.can_return"
                    variant="outline"
                    @click="returnDialogOpen = true"
                >
                    <RotateCcw class="size-4" />Proses retur
                </Button>
                <Button
                    v-if="sale.can_void"
                    variant="destructive"
                    @click="voidDialogOpen = true"
                >
                    <Ban class="size-4" />Batalkan transaksi
                </Button>
                <Button v-if="storedReceiptLines" @click="printReceipt"
                    ><Printer class="size-4" />Cetak struk</Button
                >
            </div>
        </header>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_auto]">
            <div class="print-hidden app-card min-w-0 divide-y overflow-hidden">
                <section class="app-card-body flex flex-col gap-5">
                    <h2 class="font-semibold">Informasi transaksi</h2>
                    <dl
                        class="grid gap-x-6 gap-y-5 text-sm sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <div>
                            <dt class="text-muted-foreground">Status</dt>
                            <dd class="mt-1">
                                <span
                                    class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                    :class="sale.status_badge_class"
                                    >{{ sale.status_label }}</span
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Lokasi</dt>
                            <dd class="mt-1 font-medium">
                                {{ sale.location ?? '—' }}
                            </dd>
                            <dd
                                v-if="sale.location_code"
                                class="text-muted-foreground font-mono text-xs"
                            >
                                {{ sale.location_code }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Mesin POS</dt>
                            <dd class="mt-1 font-medium">
                                {{ sale.pos_machine }}
                            </dd>
                            <dd class="text-muted-foreground font-mono text-xs">
                                {{ sale.pos_machine_code }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Kasir</dt>
                            <dd class="mt-1 font-medium">{{ sale.cashier }}</dd>
                            <dd
                                v-if="sale.cashier_username"
                                class="text-muted-foreground text-xs"
                            >
                                {{ sale.cashier_username }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Shift</dt>
                            <dd class="mt-1 font-medium">
                                {{ sale.shift.status_label }}
                            </dd>
                            <dd class="text-muted-foreground text-xs">
                                Dibuka {{ sale.shift.opened_at }}
                            </dd>
                            <dd
                                v-if="sale.shift.closed_at"
                                class="text-muted-foreground text-xs"
                            >
                                Ditutup {{ sale.shift.closed_at }}
                            </dd>
                            <dd v-if="sale.shift.report_url" class="mt-1">
                                <Link
                                    :href="sale.shift.report_url"
                                    class="text-primary text-xs font-medium hover:underline"
                                    >Lihat laporan Shift</Link
                                >
                            </dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <div
                        class="flex items-center justify-between gap-3 px-5 pt-5 pb-4"
                    >
                        <h2 class="font-semibold">Barang Terjual</h2>
                        <span class="text-muted-foreground">
                            {{ sale.items_count_label }}
                        </span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-180 text-sm">
                            <thead class="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th class="py-2 pr-3 pl-5 text-left">
                                        Produk
                                    </th>
                                    <th class="px-3 py-2 text-right">Harga</th>
                                    <th class="px-3 py-2 text-right">Jumlah</th>
                                    <th class="px-3 py-2 text-right">
                                        Diskon %
                                    </th>
                                    <th class="px-3 py-2 text-right">
                                        Diskon (Rp)
                                    </th>
                                    <th class="py-2 pr-5 pl-3 text-right">
                                        Subtotal (Rp)
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in sale.items"
                                    :key="item.id"
                                    class="border-t"
                                >
                                    <td class="py-2 pr-3 pl-5">
                                        <p class="font-semibold">
                                            {{ item.name }}
                                        </p>
                                        <p
                                            class="text-muted-foreground font-mono text-xs"
                                        >
                                            {{ item.barcode || '—' }}
                                        </p>
                                        <p
                                            v-if="
                                                item.discount &&
                                                item.discount_reason
                                            "
                                            class="text-destructive mt-1 text-xs"
                                        >
                                            Alasan diskon:
                                            {{ item.discount_reason }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <p>{{ item.unit_price_formatted }}</p>
                                        <span
                                            v-if="
                                                item.price_type === 'wholesale'
                                            "
                                            class="border-primary/20 bg-primary/10 text-primary mt-1 inline-block rounded-md border px-1.5 py-0.5 text-[11px] font-semibold"
                                            >{{ item.price_type_label }}</span
                                        >
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <p>
                                            {{ item.quantity_label }}
                                            {{ item.unit || 'pcs' }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <template
                                            v-if="
                                                item.effective_discount_percentage_label
                                            "
                                        >
                                            {{
                                                item.effective_discount_percentage_label
                                            }}
                                        </template>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >—</span
                                        >
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <template v-if="item.discount">
                                            -{{ item.discount_formatted }}
                                        </template>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >—</span
                                        >
                                    </td>
                                    <td class="py-2 pr-5 pl-3 text-right">
                                        <p class="font-semibold">
                                            {{ item.total_formatted }}
                                        </p>
                                        <p
                                            v-if="item.receipt_discount"
                                            class="text-muted-foreground text-xs"
                                            title="Setelah diskon; dasar nilai retur"
                                        >
                                            Bersih
                                            {{ item.net_total_formatted }}
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        class="ml-auto max-w-sm space-y-3 border-t p-5 text-sm"
                    >
                        <div class="flex justify-between">
                            <span class="text-muted-foreground">Subtotal</span>
                            <span>{{ sale.subtotal_formatted }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Diskon
                                <template
                                    v-if="
                                        sale.receipt_discount_percentage_label
                                    "
                                >
                                    {{ sale.receipt_discount_percentage_label }}
                                </template>
                            </span>
                            <span>{{
                                sale.receipt_discount
                                    ? `-${sale.receipt_discount_formatted}`
                                    : sale.receipt_discount_formatted
                            }}</span>
                        </div>
                        <div
                            v-if="sale.discount_reason"
                            class="flex justify-between gap-6"
                        >
                            <span class="text-muted-foreground"
                                >Alasan Diskon</span
                            >
                            <span class="text-right">{{
                                sale.discount_reason
                            }}</span>
                        </div>
                        <div
                            class="flex justify-between border-t pt-3 text-base font-semibold"
                        >
                            <span>Total Transaksi</span>
                            <span>{{ sale.total_formatted }}</span>
                        </div>
                    </div>
                </section>

                <section>
                    <h2 class="px-5 pt-5 font-semibold">Pembayaran</h2>
                    <div class="divide-y">
                        <div
                            v-for="payment in sale.payments"
                            :key="payment.id"
                            class="px-5 py-4 text-sm"
                        >
                            <div
                                class="flex items-baseline justify-between gap-4 font-semibold"
                            >
                                <span>{{ payment.method }}</span>
                                <span>{{ payment.amount_formatted }}</span>
                            </div>
                            <dl class="mt-3 space-y-2">
                                <div class="flex justify-between gap-6">
                                    <dt class="text-muted-foreground">
                                        Diterima
                                    </dt>
                                    <dd>
                                        {{ payment.amount_received_formatted }}
                                    </dd>
                                </div>
                                <div
                                    v-if="payment.change_amount"
                                    class="flex justify-between gap-6"
                                >
                                    <dt class="text-muted-foreground">
                                        Kembalian
                                    </dt>
                                    <dd>
                                        {{ payment.change_amount_formatted }}
                                    </dd>
                                </div>
                                <div
                                    v-if="payment.reference"
                                    class="flex justify-between gap-6"
                                >
                                    <dt class="text-muted-foreground">
                                        Referensi
                                    </dt>
                                    <dd class="text-right font-mono break-all">
                                        {{ payment.reference }}
                                    </dd>
                                </div>
                                <div
                                    v-for="field in payment.fields"
                                    :key="field.key"
                                    class="flex justify-between gap-6"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ field.label }}
                                    </dt>
                                    <dd class="text-right break-all">
                                        {{ field.value }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </section>

                <section class="app-card-body flex flex-col gap-5">
                    <div class="flex items-center gap-3">
                        <History class="text-primary size-5" />
                        <div>
                            <h2 class="font-semibold">Jejak transaksi</h2>
                            <p class="text-muted-foreground mt-1 text-sm">
                                Riwayat pembayaran dan setiap koreksi yang
                                tercatat.
                            </p>
                        </div>
                    </div>
                    <div>
                        <ol class="relative ml-2 border-l pl-6">
                            <li
                                v-for="entry in sale.returns"
                                :key="entry.id"
                                class="relative pb-6 last:pb-0"
                            >
                                <span
                                    class="bg-background absolute top-1 left-[-1.9rem] flex size-4 items-center justify-center rounded-full border-2 border-amber-500"
                                >
                                    <span
                                        class="size-1.5 rounded-full bg-amber-500"
                                    />
                                </span>
                                <div
                                    class="flex flex-wrap items-start justify-between gap-2"
                                >
                                    <div>
                                        <p class="font-semibold">
                                            {{ entry.type_label }}
                                            <Link
                                                :href="entry.url"
                                                class="text-primary ml-1 hover:underline"
                                                >{{
                                                    entry.receipt_number
                                                }}</Link
                                            >
                                        </p>
                                        <p
                                            class="text-muted-foreground mt-1 text-sm"
                                        >
                                            {{ entry.reason }}
                                        </p>
                                    </div>
                                    <p class="text-muted-foreground text-xs">
                                        {{ entry.processed_at }} ·
                                        {{ entry.processor }}
                                    </p>
                                </div>
                            </li>
                            <li class="relative">
                                <span
                                    class="bg-background absolute top-1 left-[-1.9rem] flex size-4 items-center justify-center rounded-full border-2 border-emerald-500"
                                >
                                    <span
                                        class="size-1.5 rounded-full bg-emerald-500"
                                    />
                                </span>
                                <p class="font-semibold">
                                    Pembayaran selesai ·
                                    {{ sale.total_formatted }}
                                </p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    {{ sale.completed_at }} · {{ sale.cashier }}
                                </p>
                            </li>
                        </ol>
                    </div>
                </section>
            </div>

            <aside
                v-if="storedReceiptLines"
                class="receipt-print overflow-x-auto rounded-xl border bg-slate-200/70 p-4"
            >
                <h2 class="sr-only">Struk</h2>
                <ReceiptPaper
                    :lines="storedReceiptLines"
                    :chars="storedReceiptChars"
                />
            </aside>
        </div>

        <Dialog v-model:open="returnDialogOpen">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Proses retur barang</DialogTitle>
                    <DialogDescription
                        >Pilih jumlah dan kondisi barang. Hanya barang layak
                        jual yang kembali ke stok tersedia.</DialogDescription
                    >
                </DialogHeader>
                <div class="max-h-[45vh] space-y-3 overflow-y-auto pr-1">
                    <div
                        v-for="item in sale.items"
                        :key="item.id"
                        class="grid gap-4 rounded-lg border p-4 sm:grid-cols-[minmax(0,1fr)_110px_180px] sm:items-center"
                    >
                        <div>
                            <p class="font-semibold">{{ item.name }}</p>
                            <p class="text-muted-foreground mt-1 text-xs">
                                Maksimum {{ item.returnable_quantity_label }}
                                {{ item.unit || 'pcs' }}
                            </p>
                        </div>
                        <Input
                            v-model.number="quantities[item.id]"
                            type="number"
                            min="0"
                            :max="item.returnable_quantity"
                            step="any"
                            :disabled="item.returnable_quantity <= 0"
                            aria-label="Jumlah retur"
                        />
                        <CustomSelect
                            :model-value="dispositions[item.id]"
                            :options="props.dispositionOptions"
                            placeholder="Kondisi barang"
                            :disabled="item.returnable_quantity <= 0"
                            @update:model-value="
                                updateDisposition(item.id, $event)
                            "
                        />
                        <CustomSelect
                            v-model="returnReasons[item.id]"
                            :options="returnReasonOptions"
                            placeholder="Alasan retur"
                            :disabled="item.returnable_quantity <= 0"
                        />
                        <Input
                            v-model="returnNotes[item.id]"
                            placeholder="Catatan item (opsional)"
                            :disabled="item.returnable_quantity <= 0"
                        />
                    </div>
                </div>
                <InputError :message="errors.items" />
                <div class="app-form-field">
                    <Label for="return-reason">Catatan retur</Label>
                    <Textarea
                        id="return-reason"
                        v-model="returnReason"
                        placeholder="Opsional"
                    />
                    <InputError :message="errors.notes" />
                </div>
                <DialogFooter>
                    <Button
                        variant="outline"
                        :disabled="processing"
                        @click="returnDialogOpen = false"
                        >Batal</Button
                    >
                    <Button
                        :disabled="processing || selectedReturnCount <= 0"
                        @click="submitReturn"
                        ><PackageCheck class="size-4" />Kembalikan
                        {{ selectedReturnCount }} barang</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="voidDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Batalkan seluruh transaksi?</DialogTitle>
                    <DialogDescription
                        >Semua barang akan dikembalikan ke stok dan pembayaran
                        {{ sale.total_formatted }} dicatat sebagai pengembalian.
                        Tindakan ini tidak dapat dibatalkan.</DialogDescription
                    >
                </DialogHeader>
                <div
                    class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-950 dark:bg-red-950/30 dark:text-red-200"
                >
                    Pembatalan hanya tersedia selama shift asal masih berjalan.
                </div>
                <div class="app-form-field">
                    <Label for="void-reason" required>Alasan pembatalan</Label>
                    <Textarea
                        id="void-reason"
                        v-model="voidReason"
                        placeholder="Contoh: transaksi terinput dua kali"
                    />
                    <InputError :message="errors.reason || errors.sale" />
                </div>
                <DialogFooter>
                    <Button
                        variant="outline"
                        :disabled="processing"
                        @click="voidDialogOpen = false"
                        >Kembali</Button
                    >
                    <Button
                        variant="destructive"
                        :disabled="processing"
                        @click="submitVoid"
                        ><Ban class="size-4" />Batalkan transaksi</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </main>
</template>
