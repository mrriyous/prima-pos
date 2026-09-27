<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    ReceiptText,
    Search,
} from '@lucide/vue';
import { computed, reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Sale = {
    id: number;
    invoice_number: string;
    completed_at: string;
    cashier: string;
    location: string | null;
    items_count: number;
    payment_method: string;
    payment_label: string;
    total: number;
    total_formatted: string;
    status: string;
    status_label: string;
    refunded_amount_formatted: string;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    sales: {
        data: Sale[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string;
        from?: string;
        to?: string;
        payment_method?: string;
        location_id?: number | null;
    };
    locations: Array<{ id: number; name: string; code: string }>;
    payment_method_options?: Array<{ value: string; label: string }>;
}>();

const paymentMethodOptions = computed(
    () =>
        props.payment_method_options ?? [
            { value: 'all', label: 'Semua metode' },
            { value: 'cash', label: 'Tunai' },
            { value: 'qris', label: 'QRIS' },
            { value: 'transfer', label: 'Transfer' },
        ],
);

const locationFilterOptions = computed(() => [
    { value: 'all', label: 'Semua lokasi' },
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: location.name,
    })),
]);

const filters = reactive({
    search: props.filters.search ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    payment_method: props.filters.payment_method ?? 'all',
    location: props.filters.location_id
        ? String(props.filters.location_id)
        : 'all',
});

function applyFilters() {
    router.get(
        '/sales',
        {
            search: filters.search || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
            payment_method:
                filters.payment_method === 'all'
                    ? undefined
                    : filters.payment_method,
            location_id:
                filters.location === 'all' ? undefined : filters.location,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters() {
    filters.search = '';
    filters.from = '';
    filters.to = '';
    filters.payment_method = 'all';
    filters.location = 'all';
    applyFilters();
}

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}

function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Riwayat Transaksi', href: '/sales' }] },
});
</script>

<template>
    <Head title="Riwayat Transaksi" />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">Riwayat Transaksi</h1>
            <p class="text-muted-foreground">
                Cari transaksi selesai dan buka kembali bukti pembayarannya.
            </p>
        </header>
        <section class="app-card p-5">
            <form
                class="grid gap-4 lg:grid-cols-2 xl:grid-cols-[minmax(220px,1fr)_160px_160px_170px_180px_auto] xl:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="sale-search">Cari transaksi</Label>
                    <div class="relative">
                        <Search
                            class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                        /><Input
                            id="sale-search"
                            v-model="filters.search"
                            class="pl-10"
                            placeholder="Nomor invoice atau nama produk"
                        />
                    </div>
                </div>
                <div class="app-form-field">
                    <Label>Dari tanggal</Label
                    ><DatePicker v-model="filters.from" />
                </div>
                <div class="app-form-field">
                    <Label>Sampai tanggal</Label
                    ><DatePicker v-model="filters.to" />
                </div>
                <div class="app-form-field">
                    <Label for="payment-method-filter">Metode bayar</Label>
                    <CustomSelect
                        id="payment-method-filter"
                        v-model="filters.payment_method"
                        :options="paymentMethodOptions"
                    />
                </div>
                <div class="app-form-field">
                    <Label for="sale-location-filter">Lokasi</Label>
                    <CustomSelect
                        id="sale-location-filter"
                        v-model="filters.location"
                        :options="locationFilterOptions"
                    />
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Terapkan</Button
                    ><Button
                        type="button"
                        size="field"
                        variant="outline"
                        @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header flex items-center justify-between">
                <div>
                    <h2 class="font-semibold">Riwayat transaksi</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ sales.total }} transaksi ditemukan
                    </p>
                </div>
                <CalendarDays class="text-primary size-5" />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Invoice</th>
                            <th class="px-5 py-3 text-left">Waktu</th>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-left">Kasir</th>
                            <th class="px-5 py-3 text-left">Pembayaran</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="sale in sales.data"
                            :key="sale.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="`/sales/${sale.invoice_number}`"
                                    class="text-primary font-semibold hover:underline"
                                    >{{ sale.invoice_number }}</Link
                                >
                                <p class="text-muted-foreground mt-1 text-xs">
                                    {{ sale.items_count }} jenis barang
                                </p>
                            </td>
                            <td class="px-5 py-4">{{ sale.completed_at }}</td>
                            <td class="px-5 py-4">{{ sale.location ?? '—' }}</td>
                            <td class="px-5 py-4">{{ sale.cashier }}</td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-md bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                                    >{{ sale.payment_label }}</span
                                >
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                                    :class="
                                        sale.status === 'completed'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'
                                            : 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300'
                                    "
                                    >{{ sale.status_label }}</span
                                >
                            </td>
                            <td class="px-5 py-4 text-right font-semibold">
                                {{ sale.total_formatted }}
                                <p
                                    v-if="sale.status !== 'completed'"
                                    class="mt-1 text-xs font-normal text-amber-700 dark:text-amber-300"
                                >
                                    Retur {{ sale.refunded_amount_formatted }}
                                </p>
                            </td>
                        </tr>
                        <tr v-if="!sales.data.length">
                            <td colspan="7" class="px-5 py-16 text-center">
                                <ReceiptText
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Transaksi tidak ditemukan
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah filter atau selesaikan transaksi baru
                                    di kasir.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="sales.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ sales.from }}–{{ sales.to }} dari
                    {{ sales.total }}
                </p>
                <div class="flex gap-1">
                    <Button
                        v-for="link in sales.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        ><Link v-if="link.url" :href="link.url" preserve-scroll
                            ><ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4" /><ChevronRight
                                v-else-if="link.label.includes('Next')"
                                class="size-4" /><span
                                v-else
                                v-html="link.label" /></Link
                        ><span v-else
                            ><ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4" /><ChevronRight
                                v-else
                                class="size-4" /></span
                    ></Button>
                </div>
            </div>
        </section>
    </main>
</template>
