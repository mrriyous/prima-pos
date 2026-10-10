<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, ReceiptText, Search } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Sale = {
    id: number;
    invoice_number: string;
    completed_at: string;
    local_date_formatted: string;
    local_time_formatted: string;
    cashier: string;
    pos_machine_code: string;
    location_code: string | null;
    location: string | null;
    items_count: number;
    payment_method: string;
    payment_label: string;
    total: number;
    total_formatted: string;
    status: string;
    status_label: string;
    status_badge_class: string;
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
        pos_machine_id?: number | null;
    };
    locations: Array<{ id: number; name: string; code: string }>;
    machines: Array<{ id: number; location_id: number; option_label: string }>;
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
    machine: props.filters.pos_machine_id
        ? String(props.filters.pos_machine_id)
        : 'all',
});

const machineFilterOptions = computed(() => [
    { value: 'all', label: 'Semua mesin POS' },
    ...props.machines
        .filter((machine) => String(machine.location_id) === filters.location)
        .map((machine) => ({
            value: String(machine.id),
            label: machine.option_label,
        })),
]);

watch(
    () => filters.location,
    () => {
        filters.machine = 'all';
    },
);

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
            pos_machine_id:
                filters.machine === 'all' ? undefined : filters.machine,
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
    filters.machine = 'all';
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
        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-[minmax(200px,1fr)_150px_150px_160px_170px_190px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative sm:col-span-2 2xl:col-span-1">
                    <Label for="sale-search" class="sr-only"
                        >Cari transaksi</Label
                    >
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="sale-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Nomor invoice atau nama produk"
                    />
                </div>
                <DatePicker v-model="filters.from" placeholder="Dari tanggal" />
                <DatePicker v-model="filters.to" placeholder="Sampai tanggal" />
                <div>
                    <Label for="payment-method-filter" class="sr-only"
                        >Metode bayar</Label
                    >
                    <CustomSelect
                        id="payment-method-filter"
                        v-model="filters.payment_method"
                        :options="paymentMethodOptions"
                    />
                </div>
                <div>
                    <Label for="sale-location-filter" class="sr-only"
                        >Lokasi</Label
                    >
                    <CustomSelect
                        id="sale-location-filter"
                        v-model="filters.location"
                        :options="locationFilterOptions"
                    />
                </div>
                <div>
                    <Label for="sale-machine-filter" class="sr-only"
                        >Mesin POS</Label
                    >
                    <CustomSelect
                        id="sale-machine-filter"
                        v-model="filters.machine"
                        :options="machineFilterOptions"
                        :disabled="filters.location === 'all'"
                    />
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button
                        type="button"
                        size="field"
                        variant="outline"
                        @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full min-w-215 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-2.5 text-left">Invoice</th>
                            <th class="px-5 py-2.5 text-center">Jumlah Item</th>
                            <th class="px-5 py-2.5 text-left">Waktu</th>
                            <th class="px-5 py-2.5 text-left">Lokasi</th>
                            <th class="px-5 py-2.5 text-left">Kasir</th>
                            <th class="px-5 py-2.5 text-left">Pembayaran</th>
                            <th class="px-5 py-2.5 text-left">Status</th>
                            <th class="px-5 py-2.5 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="sale in sales.data"
                            :key="sale.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-2 whitespace-nowrap">
                                <Link
                                    :href="`/sales/${sale.invoice_number}`"
                                    class="text-primary font-medium hover:underline"
                                    >{{ sale.invoice_number }}</Link
                                >
                            </td>
                            <td class="px-5 py-2 text-center">
                                {{ sale.items_count }}
                            </td>
                            <td class="px-5 py-2 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ sale.local_date_formatted }}</span>
                                    <span
                                        class="text-muted-foreground text-xs"
                                        >{{ sale.local_time_formatted }}</span
                                    >
                                </div>
                            </td>
                            <td class="px-5 py-2 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ sale.location ?? '—' }}</span>
                                    <span
                                        class="text-muted-foreground text-xs"
                                        >{{ sale.location_code }}</span
                                    >
                                </div>
                            </td>
                            <td class="px-5 py-2 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ sale.cashier }}</span>
                                    <span
                                        class="text-muted-foreground text-xs"
                                        >{{ sale.pos_machine_code }}</span
                                    >
                                </div>
                            </td>
                            <td class="px-5 py-2">
                                <span
                                    class="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                                    >{{ sale.payment_label }}</span
                                >
                            </td>
                            <td class="px-5 py-2">
                                <span
                                    class="rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="sale.status_badge_class"
                                    >{{ sale.status_label }}</span
                                >
                            </td>
                            <td
                                class="px-5 py-2 text-right font-semibold whitespace-nowrap"
                            >
                                {{ sale.total_formatted }}
                            </td>
                        </tr>
                        <tr v-if="!sales.data.length">
                            <td colspan="8" class="px-5 py-16 text-center">
                                <ReceiptText
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Transaksi tidak ditemukan
                                </h3>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="sales.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ sales.from }}–{{ sales.to }} dari
                    {{ sales.total }} transaksi
                </p>
                <div v-if="sales.links.length > 3" class="flex gap-1">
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
