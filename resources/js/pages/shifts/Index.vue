<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Search, WalletCards } from '@lucide/vue';
import { computed, reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type ShiftRow = {
    id: number;
    status: string;
    status_label: string;
    cashier_name: string;
    pos_machine_name: string;
    pos_machine_code: string;
    location_name: string | null;
    location_code: string | null;
    opened_date_formatted: string;
    opened_time_formatted: string;
    closed_date_formatted: string | null;
    closed_time_formatted: string | null;
    sale_count: number;
    expected_balance_formatted: string;
    difference_formatted: string | null;
    difference_status: 'short' | 'over' | 'even' | 'uncounted' | null;
    report_url: string;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    shifts: {
        data: ShiftRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string | null;
        status?: string | null;
        location_id?: number | null;
        from?: string | null;
        to?: string | null;
    };
    locations: Array<{ id: number; name: string; code: string }>;
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? 'all',
    location: props.filters.location_id
        ? String(props.filters.location_id)
        : 'all',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const locationFilterOptions = computed(() => [
    { value: 'all', label: 'Semua lokasi' },
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: location.name,
    })),
]);

const statusOptions = [
    { value: 'all', label: 'Semua status' },
    { value: 'open', label: 'Sedang berjalan' },
    { value: 'closed', label: 'Sudah ditutup' },
];

function applyFilters() {
    router.get(
        '/shifts',
        {
            search: filters.search || undefined,
            status: filters.status === 'all' ? undefined : filters.status,
            location_id:
                filters.location === 'all' ? undefined : filters.location,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters() {
    filters.search = '';
    filters.status = 'all';
    filters.location = 'all';
    filters.from = '';
    filters.to = '';
    applyFilters();
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Riwayat Shift', href: '/shifts' }] },
});
</script>

<template>
    <Head title="Riwayat Shift" />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">Riwayat Shift</h1>
            <p class="text-muted-foreground">
                Pantau Shift aktif, saldo kas, dan transaksi setiap kasir.
            </p>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-[minmax(200px,1fr)_150px_150px_180px_170px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative sm:col-span-2 2xl:col-span-1">
                    <Label for="shift-search" class="sr-only">Cari Shift</Label>
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="shift-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Kasir, mesin POS, atau lokasi"
                    />
                </div>
                <DatePicker v-model="filters.from" placeholder="Dari tanggal" />
                <DatePicker v-model="filters.to" placeholder="Sampai tanggal" />
                <div>
                    <Label for="shift-location-filter" class="sr-only"
                        >Lokasi</Label
                    >
                    <CustomSelect
                        id="shift-location-filter"
                        v-model="filters.location"
                        :options="locationFilterOptions"
                    />
                </div>
                <div>
                    <Label for="shift-status-filter" class="sr-only"
                        >Status</Label
                    >
                    <CustomSelect
                        id="shift-status-filter"
                        v-model="filters.status"
                        :options="statusOptions"
                    />
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button
                        type="button"
                        size="field"
                        variant="outline"
                        @click="resetFilters"
                    >
                        Reset
                    </Button>
                </div>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full min-w-264 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Kasir</th>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-left">Mesin POS</th>
                            <th class="px-5 py-3 text-left">Dibuka</th>
                            <th class="px-5 py-3 text-left">Ditutup</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-right">Transaksi</th>
                            <th class="px-5 py-3 text-right">Kas sistem</th>
                            <th class="px-5 py-3 text-right">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="shift in shifts.data"
                            :key="shift.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="shift.report_url"
                                    class="text-primary font-semibold hover:underline"
                                >
                                    {{ shift.cashier_name }}
                                </Link>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ shift.location_name ?? '—' }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        shift.location_code
                                    }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ shift.pos_machine_name }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        shift.pos_machine_code
                                    }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ shift.opened_date_formatted }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        shift.opened_time_formatted
                                    }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div
                                    v-if="shift.closed_date_formatted"
                                    class="flex flex-col"
                                >
                                    <span>{{ shift.closed_date_formatted }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        shift.closed_time_formatted
                                    }}</span>
                                </div>
                                <template v-else>—</template>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                    :class="
                                        shift.status === 'open'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{ shift.status_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right font-medium">
                                {{ shift.sale_count }}
                            </td>
                            <td
                                class="px-5 py-4 text-right font-semibold whitespace-nowrap"
                            >
                                {{ shift.expected_balance_formatted }}
                            </td>
                            <td
                                class="px-5 py-4 text-right font-semibold whitespace-nowrap"
                                :class="{
                                    'text-destructive':
                                        shift.difference_status === 'short',
                                    'text-amber-700':
                                        shift.difference_status === 'over',
                                    'text-muted-foreground':
                                        shift.difference_status === null ||
                                        shift.difference_status === 'uncounted',
                                }"
                            >
                                {{ shift.difference_formatted ?? '—' }}
                            </td>
                        </tr>
                        <tr v-if="!shifts.data.length">
                            <td colspan="9" class="px-5 py-16 text-center">
                                <WalletCards
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Shift tidak ditemukan
                                </h3>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="shifts.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ shifts.from }}–{{ shifts.to }} dari
                    {{ shifts.total }} Shift
                </p>
                <div v-if="shifts.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in shifts.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4"
                            />
                            <ChevronRight
                                v-else-if="link.label.includes('Next')"
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft
                                v-if="link.label.includes('Previous')"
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
