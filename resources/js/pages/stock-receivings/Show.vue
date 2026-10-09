<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { PackagePlus, Pencil, Trash2 } from '@lucide/vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Button } from '@/components/ui/button';

type Item = {
    id: number;
    product_name: string;
    sku: string | null;
    unit_name: string;
    unit_abbreviation: string;
    quantity: number;
    base_quantity: number;
    base_unit: string;
    old_stock: number | null;
    new_stock: number | null;
    unit_cost: number | null;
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
    items: Item[];
    movements: Movement[];
};

const props = defineProps<{
    receiving: Receiving;
    can: { edit: boolean; delete: boolean };
}>();

const formatNumber = (value: number | null): string => {
    if (value === null) return '—';
    return new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 4,
    }).format(value);
};

const formatMoney = (value: number | null): string => {
    if (value === null) return '—';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
};

async function deleteDraft(): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Hapus draft penerimaan?',
        description: 'Draft akan dihapus dan tidak menambah stok.',
        confirmLabel: 'Hapus draft',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;
    router.delete(`/stock-receivings/${props.receiving.id}`);
}

defineOptions({
    layout: (pageProps: { receiving: Receiving }) => ({
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Penerimaan Stok', href: '/stock-receivings' },
            { title: pageProps.receiving.number },
        ],
    }),
});
</script>

<template>
    <Head :title="receiving.number" />
    <main class="app-page">
        <header
            class="app-page-header flex flex-wrap items-start justify-between gap-4"
        >
            <div>
                <div class="mb-2 flex flex-wrap items-center gap-2">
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
                <p class="text-muted-foreground">
                    {{ receiving.reason_label }} ·
                    {{ receiving.received_at_display }} ·
                    {{ receiving.branch }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.edit" as-child>
                    <Link :href="`/stock-receivings/${receiving.id}/edit`">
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

        <section class="grid gap-6 lg:grid-cols-3">
            <div class="app-card lg:col-span-1">
                <div class="app-card-header">
                    <h2 class="font-semibold">Informasi</h2>
                </div>
                <div class="app-card-body space-y-4 text-sm">
                    <div>
                        <p class="text-muted-foreground">Cabang Tujuan</p>
                        <p class="font-medium">{{ receiving.branch }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Tanggal Penerimaan</p>
                        <p class="font-medium">
                            {{ receiving.received_at_display }}
                        </p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Alasan Penerimaan</p>
                        <p class="font-medium">{{ receiving.reason_label }}</p>
                    </div>
                    <div v-if="receiving.supplier_name">
                        <p class="text-muted-foreground">Supplier</p>
                        <p class="font-medium">{{ receiving.supplier_name }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Dibuat oleh</p>
                        <p class="font-medium">{{ receiving.created_by }}</p>
                    </div>
                    <div v-if="receiving.completed_at">
                        <p class="text-muted-foreground">Diselesaikan</p>
                        <p class="font-medium">
                            {{ receiving.completed_by }} ·
                            {{ receiving.completed_at }}
                        </p>
                    </div>
                    <div v-if="receiving.notes">
                        <p class="text-muted-foreground">Catatan</p>
                        <p class="font-medium whitespace-pre-wrap">
                            {{ receiving.notes }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="app-card overflow-hidden lg:col-span-2">
                <div class="app-card-header flex items-center justify-between">
                    <div>
                        <h2 class="font-semibold">Daftar produk</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            {{ receiving.items.length }} baris produk
                        </p>
                    </div>
                    <PackagePlus class="text-primary size-5" />
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-180 text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 text-left">Produk</th>
                                <th class="px-4 py-3 text-right">Jumlah</th>
                                <th class="px-4 py-3 text-right">
                                    Satuan dasar
                                </th>
                                <th class="px-4 py-3 text-right">Stok</th>
                                <th class="px-4 py-3 text-right">Modal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in receiving.items"
                                :key="item.id"
                                class="border-t"
                            >
                                <td class="px-4 py-3">
                                    <p class="font-semibold">
                                        {{ item.product_name }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ item.sku }} ·
                                        {{ item.unit_name }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    {{ formatNumber(item.quantity) }}
                                    {{ item.unit_abbreviation }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    {{ formatNumber(item.base_quantity) }}
                                    {{ item.base_unit }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    <template
                                        v-if="
                                            item.old_stock !== null &&
                                            item.new_stock !== null
                                        "
                                    >
                                        {{ formatNumber(item.old_stock) }} →
                                        {{ formatNumber(item.new_stock) }}
                                    </template>
                                    <template v-else>—</template>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    {{ formatMoney(item.unit_cost) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section
            v-if="receiving.movements.length"
            class="app-card overflow-hidden"
        >
            <div class="app-card-header">
                <h2 class="font-semibold">Pergerakan stok terkait</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Transaksi inventori yang dicatat oleh penerimaan ini.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Nomor</th>
                            <th class="px-5 py-3 text-left">Tipe</th>
                            <th class="px-5 py-3 text-left">Waktu</th>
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
            <div class="border-t px-5 py-3">
                <Link
                    href="/inventory/movements"
                    class="text-primary text-sm font-medium hover:underline"
                >
                    Buka Stock Movements
                </Link>
            </div>
        </section>
    </main>
</template>
