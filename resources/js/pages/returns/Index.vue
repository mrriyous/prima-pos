<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, RotateCcw, Search } from '@lucide/vue';
import { computed, reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type RefundRow = {
    id: number;
    receipt_number: string;
    original_invoice_number: string;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    local_date_formatted: string;
    local_time_formatted: string;
    location: string | null;
    location_code: string | null;
    cashier: string;
    pos_machine: string | null;
    pos_machine_code: string | null;
    items_count: number;
    quantity: number;
    refund_method: string;
    refund_method_label: string;
    total_amount_formatted: string;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    returns: {
        data: RefundRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string;
        from?: string;
        to?: string;
        refund_method?: string;
        type?: string;
        location_id?: number | null;
    };
    locations: Array<{ id: number; name: string; code: string }>;
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    refund_method: props.filters.refund_method ?? 'all',
    type: props.filters.type ?? 'all',
    location: props.filters.location_id
        ? String(props.filters.location_id)
        : 'all',
});
const methodOptions = [
    { value: 'all', label: 'Semua metode' },
    { value: 'cash', label: 'Tunai' },
    { value: 'bank_transfer', label: 'Transfer bank' },
];
const typeOptions = [
    { value: 'all', label: 'Semua jenis' },
    { value: 'return', label: 'Pengembalian' },
    { value: 'void', label: 'Pembatalan' },
];
const locationOptions = computed(() => [
    { value: 'all', label: 'Semua lokasi' },
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: location.name,
    })),
]);

function applyFilters(): void {
    router.get(
        '/returns',
        {
            search: filters.search || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
            refund_method:
                filters.refund_method === 'all'
                    ? undefined
                    : filters.refund_method,
            type: filters.type === 'all' ? undefined : filters.type,
            location_id:
                filters.location === 'all' ? undefined : filters.location,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters(): void {
    filters.search = '';
    filters.from = '';
    filters.to = '';
    filters.refund_method = 'all';
    filters.type = 'all';
    filters.location = 'all';
    applyFilters();
}

function formatQuantity(value: number): string {
    return Number.isInteger(value)
        ? String(value)
        : String(value).replace('.', ',');
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Riwayat Refund', href: '/returns' }] },
});
</script>

<template>
    <Head title="Riwayat Refund" />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">Riwayat Refund</h1>
            <p class="text-muted-foreground">
                Telusuri setiap pengembalian dana melalui nomor refund yang
                terpisah dari transaksi asal.
            </p>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(220px,1fr)_150px_150px_160px_150px_170px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative sm:col-span-2 xl:col-span-1">
                    <Label for="refund-search" class="sr-only"
                        >Cari refund</Label
                    >
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="refund-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Nomor refund, invoice, produk, kasir"
                    />
                </div>
                <DatePicker v-model="filters.from" placeholder="Dari tanggal" />
                <DatePicker v-model="filters.to" placeholder="Sampai tanggal" />
                <CustomSelect
                    v-model="filters.refund_method"
                    :options="methodOptions"
                />
                <CustomSelect v-model="filters.type" :options="typeOptions" />
                <CustomSelect
                    v-model="filters.location"
                    :options="locationOptions"
                />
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
                <table class="w-full min-w-245 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-2.5 text-left">Nomor refund</th>
                            <th class="px-4 py-2.5 text-left">
                                Transaksi asal
                            </th>
                            <th class="px-4 py-2.5 text-left">Waktu</th>
                            <th class="px-4 py-2.5 text-left">Lokasi</th>
                            <th class="px-4 py-2.5 text-left">Kasir</th>
                            <th class="px-4 py-2.5 text-center">Barang</th>
                            <th class="px-4 py-2.5 text-left">Refund</th>
                            <th class="px-4 py-2.5 text-left">Status</th>
                            <th class="px-5 py-2.5 text-right">Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="refund in returns.data"
                            :key="refund.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-2.5 whitespace-nowrap">
                                <Link
                                    :href="`/returns/${refund.receipt_number}`"
                                    class="text-primary font-semibold hover:underline"
                                >
                                    {{ refund.receipt_number }}
                                </Link>
                                <p class="text-muted-foreground text-xs">
                                    {{ refund.type_label }}
                                </p>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <Link
                                    :href="`/sales/${refund.original_invoice_number}`"
                                    class="font-medium hover:underline"
                                >
                                    {{ refund.original_invoice_number }}
                                </Link>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <p>{{ refund.local_date_formatted }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ refund.local_time_formatted }}
                                </p>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <p>{{ refund.location ?? '—' }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ refund.location_code }}
                                </p>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <p>{{ refund.cashier }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ refund.pos_machine_code }}
                                </p>
                            </td>
                            <td
                                class="px-4 py-2.5 text-center whitespace-nowrap"
                            >
                                <p class="font-medium">
                                    {{ formatQuantity(refund.quantity) }}
                                </p>
                                <p class="text-muted-foreground text-xs">
                                    {{ refund.items_count }} baris
                                </p>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                {{ refund.refund_method_label }}
                            </td>
                            <td class="px-4 py-2.5">
                                <span
                                    class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                    :class="
                                        refund.status === 'completed'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : 'border-amber-200 bg-amber-50 text-amber-800'
                                    "
                                    >{{ refund.status_label }}</span
                                >
                            </td>
                            <td
                                class="px-5 py-2.5 text-right font-semibold whitespace-nowrap"
                            >
                                {{ refund.total_amount_formatted }}
                            </td>
                        </tr>
                        <tr v-if="!returns.data.length">
                            <td colspan="9" class="px-5 py-16 text-center">
                                <RotateCcw
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Refund tidak ditemukan
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah filter atau cari nomor transaksi lain.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="returns.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ returns.from }}–{{ returns.to }} dari
                    {{ returns.total }} refund
                </p>
                <div v-if="returns.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in returns.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft
                                v-if="/previous|sebelumnya|«/i.test(link.label)"
                                class="size-4"
                            />
                            <ChevronRight
                                v-else-if="
                                    /next|selanjutnya|»/i.test(link.label)
                                "
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft
                                v-if="/previous|sebelumnya|«/i.test(link.label)"
                                class="size-4"
                            />
                            <ChevronRight v-else class="size-4" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>
    </main>
</template>
