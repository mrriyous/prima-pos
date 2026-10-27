<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Button } from '@/components/ui/button';

type Item = {
    id: number;
    product_name: string;
    sku: string | null;
    notes: string | null;
    quantity_label: string;
    base_quantity_label: string;
    old_stock_label: string | null;
    new_stock_label: string | null;
    unit_cost_label: string | null;
    subtotal_label: string | null;
    allocated_delivery_cost_label: string;
    landed_subtotal_label: string | null;
};

type Movement = {
    id: number;
    number: string;
    type: string;
    type_label: string;
    occurred_at: string;
};

type Receiving = {
    id: number;
    number: string;
    received_at_display: string;
    branch: string;
    reason_label: string;
    supplier_name: string | null;
    notes: string | null;
    status: string;
    status_label: string;
    created_by: string;
    completed_by: string | null;
    completed_at: string | null;
    total_cost_label: string | null;
    delivery_cost_label: string;
    landed_total_label: string | null;
    items: Item[];
    movements: Movement[];
};

const props = defineProps<{
    receiving: Receiving;
    can: { edit: boolean; delete: boolean };
}>();

async function deleteDraft(): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Hapus draft penerimaan?',
        description: 'Draft akan dihapus dan tidak menambah stok.',
        confirmLabel: 'Hapus draft',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;
    router.delete(`/stock-receivings/${props.receiving.number}`);
}

defineOptions({
    layout: (pageProps: { receiving: Receiving }) => ({
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Stock Receiving', href: '/stock-receivings' },
            { title: pageProps.receiving.number },
        ],
    }),
});
</script>

<template>
    <Head :title="receiving.number" />
    <main class="app-page">
        <header
            class="app-page-header gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="app-page-title">{{ receiving.number }}</h1>
                <span
                    class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                    :class="
                        receiving.status === 'completed'
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            : 'border-amber-200 bg-amber-50 text-amber-800'
                    "
                >
                    {{ receiving.status_label }}
                </span>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.edit" as-child>
                    <Link :href="`/stock-receivings/${receiving.number}/edit`">
                        <Pencil class="size-4" />
                        Edit draft
                    </Link>
                </Button>
                <Button
                    v-if="can.delete"
                    type="button"
                    variant="outline"
                    class="border-destructive/40 text-destructive"
                    @click="deleteDraft"
                >
                    <Trash2 class="size-4" />
                    Hapus draft
                </Button>
            </div>
        </header>

        <section class="app-card">
            <dl
                class="app-card-body grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                <div>
                    <dt class="text-muted-foreground">Cabang Tujuan</dt>
                    <dd class="mt-1 font-medium">{{ receiving.branch }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Tanggal Penerimaan</dt>
                    <dd class="mt-1 font-medium">
                        {{ receiving.received_at_display }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Alasan Penerimaan</dt>
                    <dd class="mt-1 font-medium">
                        {{ receiving.reason_label }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Supplier</dt>
                    <dd class="mt-1 font-medium">
                        {{ receiving.supplier_name ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Dibuat oleh</dt>
                    <dd class="mt-1 font-medium">{{ receiving.created_by }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Diselesaikan oleh</dt>
                    <dd class="mt-1 font-medium">
                        {{ receiving.completed_by ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Waktu Selesai</dt>
                    <dd class="mt-1 font-medium">
                        {{ receiving.completed_at ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Total Modal</dt>
                    <dd class="mt-1 font-semibold tabular-nums">
                        {{ receiving.total_cost_label ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Biaya pengiriman masuk</dt>
                    <dd class="mt-1 font-medium">{{ receiving.delivery_cost_label }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Nilai persediaan total</dt>
                    <dd class="mt-1 font-semibold">{{ receiving.landed_total_label ?? '—' }}</dd>
                </div>
                <div v-if="receiving.notes" class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-muted-foreground">Catatan</dt>
                    <dd class="mt-1 font-medium whitespace-pre-wrap">
                        {{ receiving.notes }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Daftar Produk</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    {{ receiving.items.length }} baris produk
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-320 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">
                                Produk
                            </th>
                            <th class="w-36 px-4 py-3 text-right font-medium">
                                Jumlah
                            </th>
                            <th class="w-36 px-4 py-3 text-right font-medium">
                                Satuan Dasar
                            </th>
                            <th class="w-40 px-4 py-3 text-right font-medium">
                                Stok Sebelum → Sesudah
                            </th>
                            <th class="w-36 px-4 py-3 text-right font-medium">
                                Modal / Satuan
                            </th>
                            <th class="w-40 px-5 py-3 text-right font-medium">
                                Subtotal
                            </th>
                            <th class="w-40 px-4 py-3 text-right font-medium">Pengiriman masuk</th>
                            <th class="w-40 px-4 py-3 text-right font-medium">Nilai persediaan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in receiving.items"
                            :key="item.id"
                            class="border-t align-top"
                        >
                            <td class="px-5 py-3">
                                <p class="font-semibold">
                                    {{ item.product_name }}
                                </p>
                                <p
                                    v-if="item.sku"
                                    class="text-muted-foreground text-xs"
                                >
                                    {{ item.sku }}
                                </p>
                                <p
                                    v-if="item.notes"
                                    class="text-muted-foreground mt-1 text-xs whitespace-pre-wrap"
                                >
                                    {{ item.notes }}
                                </p>
                            </td>
                            <td
                                class="px-4 py-3 text-right font-medium whitespace-nowrap tabular-nums"
                            >
                                {{ item.quantity_label }}
                            </td>
                            <td
                                class="text-muted-foreground px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ item.base_quantity_label }}
                            </td>
                            <td
                                class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                <template
                                    v-if="
                                        item.old_stock_label !== null &&
                                        item.new_stock_label !== null
                                    "
                                >
                                    <span class="text-muted-foreground">
                                        {{ item.old_stock_label }}
                                    </span>
                                    →
                                    <span class="font-medium">
                                        {{ item.new_stock_label }}
                                    </span>
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td
                                class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ item.unit_cost_label ?? '—' }}
                            </td>
                            <td
                                class="px-5 py-3 text-right font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ item.subtotal_label ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums">{{ item.allocated_delivery_cost_label }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums">{{ item.landed_subtotal_label ?? '—' }}</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="receiving.total_cost_label">
                        <tr class="bg-muted/30 border-t">
                            <td
                                colspan="5"
                                class="px-4 py-3 text-right font-semibold"
                            >
                                Total
                            </td>
                            <td
                                class="px-5 py-3 text-right font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ receiving.total_cost_label }}
                            </td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ receiving.delivery_cost_label }}</td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ receiving.landed_total_label }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <section
            v-if="receiving.movements.length"
            class="app-card overflow-hidden"
        >
            <div
                class="app-card-header flex flex-wrap items-start justify-between gap-3"
            >
                <div>
                    <h2 class="font-semibold">Mutasi Stok Terkait</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Pergerakan stok yang dicatat oleh penerimaan ini.
                    </p>
                </div>
                <Link
                    :href="`/inventory/movements?search=${encodeURIComponent(receiving.number)}`"
                    class="text-primary text-sm font-medium hover:underline"
                >
                    Lihat di Riwayat Mutasi Stok
                </Link>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">
                                Nomor
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Tipe
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Waktu
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="movement in receiving.movements"
                            :key="movement.id"
                            class="border-t"
                        >
                            <td class="px-5 py-3 font-medium">
                                {{ movement.number }}
                            </td>
                            <td class="px-5 py-3">{{ movement.type_label }}</td>
                            <td class="px-5 py-3">
                                {{ movement.occurred_at }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
