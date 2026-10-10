<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp } from '@lucide/vue';

type Item = {
    id: number;
    product_name: string;
    sku: string | null;
    base_quantity: number;
    quantity_label: string;
    target_quantity_label: string | null;
    base_quantity_label: string;
    old_stock_label: string | null;
    new_stock_label: string | null;
};

type Movement = {
    id: number;
    number: string;
    type_label: string;
    occurred_at: string;
};

type Adjustment = {
    id: number;
    number: string;
    status: string;
    status_label: string;
    reason_label: string;
    notes: string | null;
    location: string | null;
    adjusted_at: string;
    created_by: string | null;
    created_at: string;
    completed_at: string | null;
    items: Item[];
    movements: Movement[];
};

defineProps<{ adjustment: Adjustment }>();

defineOptions({
    layout: (pageProps: { adjustment: Adjustment }) => ({
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Stock Adjustment', href: '/inventory/adjustments' },
            { title: pageProps.adjustment.number },
        ],
    }),
});
</script>

<template>
    <Head :title="adjustment.number" />
    <main class="app-page">
        <header
            class="app-page-header gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="app-page-title">{{ adjustment.number }}</h1>
                <span
                    class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                    :class="
                        adjustment.status === 'completed'
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            : 'border-amber-200 bg-amber-50 text-amber-800'
                    "
                >
                    {{ adjustment.status_label }}
                </span>
            </div>
        </header>

        <section class="app-card">
            <dl
                class="app-card-body grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                <div>
                    <dt class="text-muted-foreground">Tanggal Penyesuaian</dt>
                    <dd class="mt-1 font-medium">
                        {{ adjustment.adjusted_at }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Lokasi</dt>
                    <dd class="mt-1 font-medium">
                        {{ adjustment.location ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Alasan</dt>
                    <dd class="mt-1 font-medium">
                        {{ adjustment.reason_label }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Dibuat oleh</dt>
                    <dd class="mt-1 font-medium">
                        {{ adjustment.created_by ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Waktu Dibuat</dt>
                    <dd class="mt-1 font-medium">
                        {{ adjustment.created_at }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Waktu Selesai</dt>
                    <dd class="mt-1 font-medium">
                        {{ adjustment.completed_at ?? '—' }}
                    </dd>
                </div>
                <div v-if="adjustment.notes" class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-muted-foreground">Catatan</dt>
                    <dd class="mt-1 font-medium whitespace-pre-wrap">
                        {{ adjustment.notes }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Daftar Produk</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    {{ adjustment.items.length }} baris produk
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-180 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">
                                Produk
                            </th>
                            <th class="w-40 px-4 py-3 text-right font-medium">
                                Perubahan
                            </th>
                            <th class="w-36 px-4 py-3 text-right font-medium">
                                Satuan Dasar
                            </th>
                            <th class="w-48 px-5 py-3 text-right font-medium">
                                Stok Sebelum → Sesudah
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in adjustment.items"
                            :key="item.id"
                            class="border-t"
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
                            </td>
                            <td class="px-4 py-3">
                                <p
                                    v-if="item.target_quantity_label"
                                    class="text-right font-medium whitespace-nowrap tabular-nums"
                                >
                                    Stok seharusnya
                                    {{ item.target_quantity_label }}
                                </p>
                                <p
                                    v-else
                                    class="flex items-center justify-end gap-1 font-semibold whitespace-nowrap tabular-nums"
                                    :class="
                                        item.base_quantity > 0
                                            ? 'text-emerald-700'
                                            : item.base_quantity < 0
                                              ? 'text-red-600'
                                              : 'text-muted-foreground'
                                    "
                                >
                                    <ChevronUp
                                        v-if="item.base_quantity > 0"
                                        class="size-4 shrink-0"
                                    />
                                    <ChevronDown
                                        v-else-if="item.base_quantity < 0"
                                        class="size-4 shrink-0"
                                    />
                                    {{ item.quantity_label }}
                                </p>
                            </td>
                            <td
                                class="text-muted-foreground px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ item.base_quantity_label }}
                            </td>
                            <td
                                class="px-5 py-3 text-right whitespace-nowrap tabular-nums"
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
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            v-if="adjustment.movements.length"
            class="app-card overflow-hidden"
        >
            <div class="app-card-header">
                <h2 class="font-semibold">Mutasi Stok Terkait</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Pergerakan stok yang dicatat oleh penyesuaian ini.
                </p>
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
                            v-for="movement in adjustment.movements"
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
