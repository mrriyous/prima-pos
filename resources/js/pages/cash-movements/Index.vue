<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Banknote, ChevronLeft, ChevronRight, Search } from '@lucide/vue';
import { computed, reactive } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type MovementRow = {
    id: number;
    type: string;
    type_label: string;
    reason: string;
    amount_formatted: string;
    occurred_date_formatted: string;
    occurred_time_formatted: string;
    cashier_name: string | null;
    pos_machine_code: string | null;
    location_name: string | null;
    location_code: string | null;
    shift_url: string | null;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    movements: {
        data: MovementRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string | null;
        type?: string | null;
        location_id?: number | null;
        from?: string | null;
        to?: string | null;
    };
    locations: Array<{ id: number; name: string; code: string }>;
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    type: props.filters.type ?? 'all',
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

const typeOptions = [
    { value: 'all', label: 'Semua jenis' },
    { value: 'cash_in', label: 'Kas masuk' },
    { value: 'cash_out', label: 'Kas keluar' },
];

function applyFilters() {
    router.get(
        '/cash-movements',
        {
            search: filters.search || undefined,
            type: filters.type === 'all' ? undefined : filters.type,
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
    filters.type = 'all';
    filters.location = 'all';
    filters.from = '';
    filters.to = '';
    applyFilters();
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kas Masuk & Keluar', href: '/cash-movements' }],
    },
});
</script>

<template>
    <Head title="Kas Masuk & Keluar" />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">Kas Masuk & Keluar</h1>
            <p class="text-muted-foreground">
                Kas yang dicatat kasir di luar penjualan selama Shift berjalan.
            </p>
        </header>

        <section class="app-card overflow-hidden">
            <form
                class="app-card-header grid gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-[minmax(200px,1fr)_150px_150px_180px_170px_auto]"
                @submit.prevent="applyFilters"
            >
                <div class="relative sm:col-span-2 2xl:col-span-1">
                    <Label for="cash-movement-search" class="sr-only"
                        >Cari kas</Label
                    >
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        id="cash-movement-search"
                        v-model="filters.search"
                        class="pl-10"
                        placeholder="Alasan, kasir, mesin POS, atau lokasi"
                    />
                </div>
                <DatePicker v-model="filters.from" placeholder="Dari tanggal" />
                <DatePicker v-model="filters.to" placeholder="Sampai tanggal" />
                <div>
                    <Label for="cash-movement-location-filter" class="sr-only"
                        >Lokasi</Label
                    >
                    <CustomSelect
                        id="cash-movement-location-filter"
                        v-model="filters.location"
                        :options="locationFilterOptions"
                    />
                </div>
                <div>
                    <Label for="cash-movement-type-filter" class="sr-only"
                        >Jenis</Label
                    >
                    <CustomSelect
                        id="cash-movement-type-filter"
                        v-model="filters.type"
                        :options="typeOptions"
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
                <table class="w-full min-w-240 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Waktu</th>
                            <th class="px-5 py-3 text-left">Jenis</th>
                            <th class="px-5 py-3 text-left">Alasan</th>
                            <th class="px-5 py-3 text-left">Kasir</th>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-right">Nominal</th>
                            <th class="px-5 py-3 text-right">Shift</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="movement in movements.data"
                            :key="movement.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{
                                        movement.occurred_date_formatted
                                    }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        movement.occurred_time_formatted
                                    }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                    :class="
                                        movement.type === 'cash_in'
                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                            : 'border-red-200 bg-red-50 text-red-700'
                                    "
                                >
                                    {{ movement.type_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">{{ movement.reason }}</td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ movement.cashier_name ?? '—' }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        movement.pos_machine_code
                                    }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="flex flex-col">
                                    <span>{{ movement.location_name ?? '—' }}</span>
                                    <span class="text-muted-foreground text-xs">{{
                                        movement.location_code
                                    }}</span>
                                </div>
                            </td>
                            <td
                                class="px-5 py-4 text-right font-semibold whitespace-nowrap"
                                :class="
                                    movement.type === 'cash_out'
                                        ? 'text-destructive'
                                        : ''
                                "
                            >
                                {{ movement.amount_formatted }}
                            </td>
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <Link
                                    v-if="movement.shift_url"
                                    :href="movement.shift_url"
                                    class="text-primary font-medium hover:underline"
                                >
                                    Lihat Shift
                                </Link>
                                <template v-else>—</template>
                            </td>
                        </tr>
                        <tr v-if="!movements.data.length">
                            <td colspan="7" class="px-5 py-16 text-center">
                                <Banknote
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Belum ada kas masuk atau keluar
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Kas dicatat dari aplikasi kasir saat Shift
                                    berjalan.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="movements.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ movements.from }}–{{ movements.to }} dari
                    {{ movements.total }} catatan
                </p>
                <div v-if="movements.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in movements.links"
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
