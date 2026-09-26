<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Ban,
    History,
    PackageCheck,
    Printer,
    RotateCcw,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { formatPercentage } from '@/lib/money';
import { notifySuccess } from '@/lib/notify';
import { printerErrorMessage } from '@/lib/printer/connection';
import { isPrinterPaired } from '@/lib/printer/preferences';
import { printSaleReceipt } from '@/lib/printer/print';
import CustomSelect from '@/components/CustomSelect.vue';
import InputError from '@/components/InputError.vue';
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

type ReturnDisposition = 'sellable' | 'damaged' | 'expired' | 'quarantine';
type Item = {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    unit: string | null;
    quantity: number;
    returned_quantity: number;
    returnable_quantity: number;
    unit_price: number;
    unit_price_formatted: string;
    subtotal: number;
    subtotal_formatted: string;
    discount: number;
    discount_formatted: string;
    manual_discount: number;
    manual_discount_formatted: string;
    discount_percentage: number | null;
    discount_reason: string | null;
    total: number;
    total_formatted: string;
};
type SaleReturn = {
    id: number;
    type: 'return' | 'void';
    type_label: string;
    amount_formatted: string;
    reason: string;
    processed_at: string;
    processor: string;
    items: Array<{
        name: string;
        quantity: number;
        unit: string | null;
        disposition: ReturnDisposition;
    }>;
};
type Sale = {
    id: number;
    invoice_number: string;
    completed_at: string;
    cashier: string;
    pos_machine: string;
    payment_method: string;
    payment_method_value: string;
    payment_reference: string | null;
    payment_fields?: Array<{ key: string; label: string; value: string }>;
    status: string;
    status_label: string;
    subtotal: number;
    subtotal_formatted: string;
    discount: number;
    discount_formatted: string;
    item_discount: number;
    item_discount_formatted: string;
    receipt_discount: number;
    receipt_discount_formatted: string;
    receipt_discount_percentage: number | null;
    discount_reason: string | null;
    total: number;
    total_formatted: string;
    amount_paid_formatted: string;
    change_amount_formatted: string;
    refunded_amount: number;
    refunded_amount_formatted: string;
    refundable_amount_formatted: string;
    can_return: boolean;
    can_void: boolean;
    items: Item[];
    returns: SaleReturn[];
};

const dispositionOptions = [
    { value: 'sellable', label: 'Layak dijual' },
    { value: 'damaged', label: 'Rusak' },
    { value: 'expired', label: 'Kedaluwarsa' },
    { value: 'quarantine', label: 'Karantina' },
];

const props = defineProps<{ sale: Sale }>();
const page = usePage();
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
const selectedReturnCount = computed(() =>
    props.sale.items.reduce(
        (total, item) => total + Math.max(0, Number(quantities[item.id] || 0)),
        0,
    ),
);

function updateDisposition(itemId: number, disposition: string): void {
    dispositions[itemId] = disposition as ReturnDisposition;
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Penjualan', href: '/sales' }] },
});

async function printReceipt(): Promise<void> {
    if (!isPrinterPaired()) {
        window.print();
        return;
    }

    try {
        await printSaleReceipt(
            {
                invoice_number: props.sale.invoice_number,
                completed_at: props.sale.completed_at,
                cashier: props.sale.cashier,
                pos_machine: props.sale.pos_machine,
                payment_method_label: props.sale.payment_method,
                payment_reference: props.sale.payment_reference,
                payment_fields: props.sale.payment_fields,
                subtotal_formatted: props.sale.subtotal_formatted,
                discount: props.sale.discount,
                discount_formatted: props.sale.discount_formatted,
                total_formatted: props.sale.total_formatted,
                amount_paid_formatted: props.sale.amount_paid_formatted,
                change_amount_formatted: props.sale.change_amount_formatted,
                items: props.sale.items.map((item) => ({
                    name: item.name,
                    barcode: item.barcode,
                    quantity: item.quantity,
                    unit: item.unit,
                    unit_price_formatted: item.unit_price_formatted,
                    subtotal_formatted: item.subtotal_formatted,
                    discount: item.discount,
                    discount_formatted: item.discount_formatted,
                    total_formatted: item.total_formatted,
                })),
            },
            {
                name: String(page.props.business?.name ?? page.props.name),
                address: page.props.business?.address,
                phone: page.props.business?.phone,
                receiptFooter: page.props.business?.receipt_footer,
            },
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

function dispositionLabel(disposition: ReturnDisposition): string {
    return {
        sellable: 'Layak dijual',
        damaged: 'Rusak',
        expired: 'Kedaluwarsa',
        quarantine: 'Karantina',
    }[disposition];
}

function submitReturn(): void {
    const items = props.sale.items
        .filter((item) => Number(quantities[item.id] || 0) > 0)
        .map((item) => ({
            sale_item_id: item.id,
            quantity: Number(quantities[item.id]),
            disposition: dispositions[item.id],
        }));
    if (!items.length) {
        errors.value = { items: 'Pilih setidaknya satu barang.' };
        return;
    }

    processing.value = true;
    errors.value = {};
    router.post(
        `/sales/${props.sale.id}/returns`,
        { reason: returnReason.value, items },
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
        `/sales/${props.sale.id}/void`,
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
                <Link
                    href="/sales"
                    class="text-muted-foreground hover:text-primary mb-3 inline-flex items-center gap-2 text-sm"
                >
                    <ArrowLeft class="size-4" />Kembali ke penjualan
                </Link>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="app-page-title">Detail transaksi</h1>
                    <span
                        class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                        :class="
                            sale.status === 'completed'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'
                                : 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300'
                        "
                        >{{ sale.status_label }}</span
                    >
                </div>
                <p class="text-muted-foreground mt-2">
                    {{ sale.invoice_number }} · {{ sale.completed_at }}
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
                <Button @click="printReceipt"
                    ><Printer class="size-4" />Cetak struk</Button
                >
            </div>
        </header>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="print-hidden min-w-0 space-y-6">
                <section class="app-card overflow-hidden">
                    <div class="app-card-header">
                        <h2 class="font-semibold">Barang terjual</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[960px] text-sm">
                            <thead class="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th class="px-5 py-3 text-left">Produk</th>
                                    <th class="px-5 py-3 text-right">Jumlah</th>
                                    <th class="px-5 py-3 text-right">
                                        Dikembalikan
                                    </th>
                                    <th class="px-5 py-3 text-right">
                                        Harga satuan
                                    </th>
                                    <th class="px-5 py-3 text-right">
                                        Subtotal
                                    </th>
                                    <th class="px-5 py-3 text-right">Diskon</th>
                                    <th class="px-5 py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in sale.items"
                                    :key="item.id"
                                    class="border-t"
                                >
                                    <td class="px-5 py-4">
                                        <p class="font-semibold">
                                            {{ item.name }}
                                        </p>
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ item.barcode || '—' }} ·
                                            {{ item.unit || 'pcs' }}
                                        </p>
                                        <p
                                            v-if="
                                                item.manual_discount &&
                                                item.discount_reason
                                            "
                                            class="text-destructive mt-1 text-xs"
                                        >
                                            Diskon item
                                            <template
                                                v-if="
                                                    item.discount_percentage !==
                                                    null
                                                "
                                            >
                                                {{
                                                    formatPercentage(
                                                        item.discount_percentage,
                                                    )
                                                }}%
                                            </template>
                                            ·
                                            {{ item.discount_reason }}
                                        </p>
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        {{ item.quantity }}
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        <span
                                            :class="
                                                item.returned_quantity
                                                    ? 'font-semibold text-amber-700 dark:text-amber-300'
                                                    : 'text-muted-foreground'
                                            "
                                        >
                                            {{ item.returned_quantity }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        {{ item.unit_price_formatted }}
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        {{ item.subtotal_formatted }}
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        {{
                                            item.discount
                                                ? `-${item.discount_formatted}`
                                                : item.discount_formatted
                                        }}
                                    </td>
                                    <td
                                        class="px-5 py-4 text-right font-semibold"
                                    >
                                        {{ item.total_formatted }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        class="ml-auto max-w-sm space-y-3 border-t p-5 text-sm"
                    >
                        <div class="flex justify-between">
                            <span class="text-muted-foreground">Subtotal</span
                            ><span>{{ sale.subtotal_formatted }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Diskon item</span
                            ><span>{{
                                sale.item_discount
                                    ? `-${sale.item_discount_formatted}`
                                    : sale.item_discount_formatted
                            }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Diskon struk
                                <template
                                    v-if="
                                        sale.receipt_discount_percentage !==
                                        null
                                    "
                                >
                                    {{
                                        formatPercentage(
                                            sale.receipt_discount_percentage,
                                        )
                                    }}%
                                </template></span
                            ><span>{{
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
                                >Alasan diskon</span
                            ><span class="text-right">{{
                                sale.discount_reason
                            }}</span>
                        </div>
                        <div
                            v-if="sale.refunded_amount"
                            class="flex justify-between text-amber-700 dark:text-amber-300"
                        >
                            <span>Sudah dikembalikan</span
                            ><span>-{{ sale.refunded_amount_formatted }}</span>
                        </div>
                        <div
                            class="flex justify-between border-t pt-3 text-base font-semibold"
                        >
                            <span>Total transaksi</span
                            ><span>{{ sale.total_formatted }}</span>
                        </div>
                    </div>
                </section>

                <section class="app-card overflow-hidden">
                    <div class="app-card-header flex items-center gap-3">
                        <History class="text-primary size-5" />
                        <div>
                            <h2 class="font-semibold">Jejak transaksi</h2>
                            <p class="text-muted-foreground mt-1 text-sm">
                                Riwayat pembayaran dan setiap koreksi yang
                                tercatat.
                            </p>
                        </div>
                    </div>
                    <div class="app-card-body">
                        <ol class="relative ml-2 border-l pl-6">
                            <li
                                v-for="entry in sale.returns"
                                :key="entry.id"
                                class="relative pb-6 last:pb-0"
                            >
                                <span
                                    class="bg-background absolute top-1 -left-[1.9rem] flex size-4 items-center justify-center rounded-full border-2 border-amber-500"
                                    ><span
                                        class="size-1.5 rounded-full bg-amber-500"
                                /></span>
                                <div
                                    class="flex flex-wrap items-start justify-between gap-2"
                                >
                                    <div>
                                        <p class="font-semibold">
                                            {{ entry.type_label }} ·
                                            {{ entry.amount_formatted }}
                                        </p>
                                        <p
                                            class="text-muted-foreground mt-1 text-sm"
                                        >
                                            {{ entry.reason }}
                                        </p>
                                        <p
                                            class="text-muted-foreground mt-2 text-xs"
                                        >
                                            {{
                                                entry.items
                                                    .map(
                                                        (item) =>
                                                            `${item.quantity} ${item.unit || 'pcs'} ${item.name} · ${dispositionLabel(item.disposition)}`,
                                                    )
                                                    .join(', ')
                                            }}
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
                                    class="bg-background absolute top-1 -left-[1.9rem] flex size-4 items-center justify-center rounded-full border-2 border-emerald-500"
                                    ><span
                                        class="size-1.5 rounded-full bg-emerald-500"
                                /></span>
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
                class="receipt-print app-card overflow-hidden bg-white text-slate-950 dark:bg-white dark:text-slate-950"
            >
                <div
                    class="border-b border-dashed border-slate-300 p-6 text-center"
                >
                    <AppLogoIcon class="mx-auto size-10" />
                    <h2 class="mt-3 text-lg font-bold">
                        {{ $page.props.business?.name ?? $page.props.name }}
                    </h2>
                    <p
                        v-if="$page.props.business?.address"
                        class="mt-1 text-xs text-slate-500 whitespace-pre-line"
                    >
                        {{ $page.props.business.address }}
                    </p>
                    <p
                        v-if="$page.props.business?.phone"
                        class="mt-1 text-xs text-slate-500"
                    >
                        {{ $page.props.business.phone }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ sale.pos_machine }}
                    </p>
                    <p
                        v-if="sale.status !== 'completed'"
                        class="mt-3 rounded border border-slate-300 px-2 py-1 text-xs font-bold"
                    >
                        {{ sale.status_label }}
                    </p>
                </div>
                <div
                    class="border-b border-dashed border-slate-300 p-5 text-xs"
                >
                    <div class="flex justify-between gap-4">
                        <span class="text-slate-500">Invoice</span
                        ><span class="font-semibold">{{
                            sale.invoice_number
                        }}</span>
                    </div>
                    <div class="mt-2 flex justify-between gap-4">
                        <span class="text-slate-500">Waktu</span
                        ><span class="text-right">{{ sale.completed_at }}</span>
                    </div>
                    <div class="mt-2 flex justify-between gap-4">
                        <span class="text-slate-500">Kasir</span
                        ><span>{{ sale.cashier }}</span>
                    </div>
                </div>
                <div
                    class="border-b border-dashed border-slate-300 p-5 text-xs"
                >
                    <div
                        v-for="item in sale.items"
                        :key="item.id"
                        class="mb-4 last:mb-0"
                    >
                        <p class="font-semibold">{{ item.name }}</p>
                        <p class="mt-0.5 text-slate-500">
                            {{ item.barcode || '—' }}
                        </p>
                        <div class="mt-1 flex justify-between text-slate-600">
                            <span
                                >{{ item.quantity }} {{ item.unit || 'pcs' }} ×
                                {{ item.unit_price_formatted }}</span
                            ><span>{{ item.subtotal_formatted }}</span>
                        </div>
                        <div
                            v-if="item.discount"
                            class="mt-1 flex justify-between text-slate-600"
                        >
                            <span>Diskon</span
                            ><span>-{{ item.discount_formatted }}</span>
                        </div>
                        <p
                            v-if="item.manual_discount && item.discount_reason"
                            class="mt-1 text-slate-500"
                        >
                            {{ item.discount_reason }}
                        </p>
                        <div
                            v-if="item.discount"
                            class="mt-1 flex justify-between font-semibold"
                        >
                            <span>Total</span
                            ><span>{{ item.total_formatted }}</span>
                        </div>
                        <p
                            v-if="item.returned_quantity"
                            class="mt-1 text-slate-500"
                        >
                            Retur: {{ item.returned_quantity }}
                            {{ item.unit || 'pcs' }}
                        </p>
                    </div>
                </div>
                <div class="p-5 text-xs">
                    <div class="flex justify-between">
                        <span>Subtotal</span
                        ><span>{{ sale.subtotal_formatted }}</span>
                    </div>
                    <div class="mt-2 flex justify-between">
                        <span>Diskon</span
                        ><span>{{
                            sale.discount
                                ? `-${sale.discount_formatted}`
                                : sale.discount_formatted
                        }}</span>
                    </div>
                    <div
                        class="my-3 flex justify-between border-y border-dashed border-slate-300 py-3 text-base font-bold"
                    >
                        <span>Total</span
                        ><span>{{ sale.total_formatted }}</span>
                    </div>
                    <div
                        v-if="sale.refunded_amount"
                        class="mb-3 flex justify-between font-semibold"
                    >
                        <span>Dikembalikan</span
                        ><span>-{{ sale.refunded_amount_formatted }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>{{ sale.payment_method }}</span
                        ><span>{{ sale.amount_paid_formatted }}</span>
                    </div>
                    <template v-if="sale.payment_fields?.length">
                        <div
                            v-for="field in sale.payment_fields"
                            :key="field.key"
                            class="mt-2 flex justify-between gap-4"
                        >
                            <span>{{ field.label }}</span
                            ><span class="text-right">{{ field.value }}</span>
                        </div>
                    </template>
                    <div
                        v-else-if="sale.payment_reference"
                        class="mt-2 flex justify-between gap-4"
                    >
                        <span>Referensi</span
                        ><span class="text-right">{{
                            sale.payment_reference
                        }}</span>
                    </div>
                    <div class="mt-2 flex justify-between">
                        <span>Kembalian</span
                        ><span>{{ sale.change_amount_formatted }}</span>
                    </div>
                    <p class="mt-6 text-center text-slate-500 whitespace-pre-line">
                        {{
                            $page.props.business?.receipt_footer ||
                            'Terima kasih sudah berbelanja.'
                        }}
                    </p>
                </div>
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
                                Maksimum {{ item.returnable_quantity }}
                                {{ item.unit || 'pcs' }}
                            </p>
                        </div>
                        <Input
                            v-model.number="quantities[item.id]"
                            type="number"
                            min="0"
                            :max="item.returnable_quantity"
                            step="1"
                            :disabled="item.returnable_quantity <= 0"
                            aria-label="Jumlah retur"
                        />
                        <CustomSelect
                            :model-value="dispositions[item.id]"
                            :options="dispositionOptions"
                            placeholder="Kondisi barang"
                            :disabled="item.returnable_quantity <= 0"
                            @update:model-value="
                                updateDisposition(item.id, $event)
                            "
                        />
                    </div>
                </div>
                <InputError :message="errors.items" />
                <div class="app-form-field">
                    <Label for="return-reason" required
                        >Alasan pengembalian</Label
                    >
                    <Textarea
                        id="return-reason"
                        v-model="returnReason"
                        placeholder="Contoh: kemasan rusak saat diterima pelanggan"
                    />
                    <InputError :message="errors.reason" />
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
