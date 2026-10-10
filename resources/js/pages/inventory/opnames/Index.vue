<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Plus, Search } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Row = {
    id: number;
    number: string | null;
    name: string;
    scheduled_date_formatted: string | null;
    scheduled_time_formatted: string | null;
    location_name: string | null;
    location_code: string | null;
    product_count: number;
    counted_label: string | null;
    status: string;
    status_label: string;
    created_by: string | null;
    created_date_formatted: string;
    created_time_formatted: string;
};
type PageLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    campaigns: {
        data: Row[];
        links: PageLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string };
}>();
const search = ref(props.filters.search ?? '');
function applyFilters() {
    router.get(
        '/inventory/stock-opnames',
        { search: search.value || undefined },
        { preserveState: true, replace: true },
    );
}
function resetFilters() {
    search.value = '';
    applyFilters();
}
function statusClass(status: string): string {
    if (status === 'completed') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700';
    }
    if (status === 'cancelled') {
        return 'border-border bg-muted text-muted-foreground';
    }
    return 'border-amber-200 bg-amber-50 text-amber-800';
}
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Inventory', href: '/inventory' },
            { title: 'Stock Opname', href: '/inventory/stock-opnames' },
        ],
    },
});
</script>

<template>
    <Head title="Stock Opname" />
    <main class="app-page">
        <header
            class="app-page-header gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Stock Opname</h1>
                <p class="text-muted-foreground mt-2">
                    Buat campaign, tugaskan kasir, lalu review hasil per lokasi.
                </p>
            </div>
            <Button as-child>
                <Link href="/inventory/stock-opnames/create">
                    <Plus class="size-4" />Buat Campaign
                </Link>
            </Button>
        </header>
        <section class="app-card overflow-hidden">
            <form
                class="app-card-header flex flex-wrap gap-3"
                @submit.prevent="applyFilters"
            >
                <div class="relative min-w-64 flex-1">
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        v-model="search"
                        class="pl-10"
                        placeholder="Nomor atau nama campaign"
                    />
                </div>
                <Button type="submit" size="field">Cari</Button>
                <Button
                    type="button"
                    size="field"
                    variant="outline"
                    @click="resetFilters"
                    >Reset</Button
                >
            </form>
            <div class="overflow-x-auto">
                <table class="w-full min-w-240 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">Nomor</th>
                            <th class="px-5 py-3 text-left font-medium">Jadwal</th>
                            <th class="px-5 py-3 text-left font-medium">Lokasi</th>
                            <th class="px-5 py-3 text-left font-medium">
                                Nama Campaign
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Jumlah Produk
                            </th>
                            <th class="px-5 py-3 text-left font-medium">Status</th>
                            <th class="px-5 py-3 text-left font-medium">User</th>
                            <th class="px-5 py-3 text-left font-medium">
                                Dibuat Pada
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in campaigns.data"
                            :key="row.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4 whitespace-nowrap">
                                <Link
                                    :href="`/inventory/stock-opnames/${row.number}`"
                                    class="text-primary font-semibold hover:underline"
                                    >{{ row.number ?? '—' }}</Link
                                >
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <template v-if="row.scheduled_date_formatted">
                                    <p>{{ row.scheduled_date_formatted }}</p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ row.scheduled_time_formatted }}
                                    </p>
                                </template>
                                <span v-else class="text-muted-foreground">—</span>
                            </td>
                            <td class="max-w-64 px-5 py-4">
                                <p class="font-medium">
                                    {{ row.location_name ?? '—' }}
                                </p>
                                <p class="text-muted-foreground truncate text-xs">
                                    {{ row.location_code }}
                                </p>
                            </td>
                            <td class="px-5 py-4">{{ row.name }}</td>
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <p class="font-medium tabular-nums">
                                    {{ row.product_count }}
                                </p>
                                <p
                                    v-if="row.counted_label"
                                    class="text-muted-foreground text-xs"
                                >
                                    {{ row.counted_label }}
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                    :class="statusClass(row.status)"
                                >
                                    {{ row.status_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">{{ row.created_by ?? '—' }}</td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <p>{{ row.created_date_formatted }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ row.created_time_formatted }}
                                </p>
                            </td>
                        </tr>
                        <tr v-if="!campaigns.data.length">
                            <td
                                colspan="8"
                                class="text-muted-foreground px-5 py-14 text-center"
                            >
                                Belum ada campaign Stock Opname.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="campaigns.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ campaigns.from }}–{{ campaigns.to }} dari
                    {{ campaigns.total }} data
                </p>
                <div v-if="campaigns.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in campaigns.links"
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
