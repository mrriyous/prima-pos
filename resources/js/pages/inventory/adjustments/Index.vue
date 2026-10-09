<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { ChevronLeft, ChevronRight, Plus, Search } from "@lucide/vue";
import { ref } from "vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";

type Row = {
    id: number;
    number: string;
    reason: string;
    notes: string | null;
    item_count: number;
    created_by: string;
    completed_at: string;
    is_draft: boolean;
};
type PageLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    adjustments: {
        data: Row[];
        links: PageLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search?: string };
}>();
const search = ref(props.filters.search ?? "");
function applyFilters() {
    router.get(
        "/inventory/adjustments",
        { search: search.value || undefined },
        { preserveState: true, replace: true },
    );
}
function resetFilters() {
    search.value = "";
    applyFilters();
}
defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Inventory", href: "/inventory" },
            { title: "Penyesuaian Stok", href: "/inventory/adjustments" },
        ],
    },
});
</script>

<template>
    <Head title="Penyesuaian Stok" />
    <main class="app-page">
        <header class="app-page-header flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="app-page-title">Penyesuaian Stok</h1>
                <p class="text-muted-foreground mt-2">
                    Tambah atau kurangi beberapa produk dengan alasan yang tercatat.
                </p>
            </div>
            <Button as-child
                ><Link href="/inventory/adjustments/create"
                    ><Plus class="size-4" />Buat Penyesuaian</Link
                ></Button
            >
        </header>
        <section class="app-card overflow-hidden">
            <form class="app-card-header flex flex-wrap gap-3" @submit.prevent="applyFilters">
                <div class="relative min-w-64 flex-1">
                    <Search
                        class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                    />
                    <Input
                        v-model="search"
                        class="pl-10"
                        placeholder="Nomor, produk, alasan, atau pembuat"
                    />
                </div>
                <Button type="submit" size="field">Cari</Button>
                <Button type="button" size="field" variant="outline" @click="resetFilters"
                    >Reset</Button
                >
            </form>
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-5 py-3">Nomor</th>
                        <th class="px-5 py-3">Alasan</th>
                        <th class="px-5 py-3">Produk</th>
                        <th class="px-5 py-3">Dibuat oleh</th>
                        <th class="px-5 py-3">Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in adjustments.data" :key="row.id" class="border-t">
                        <td class="px-5 py-4 font-medium">{{ row.number }}</td>
                        <td class="px-5 py-4">
                            <div>{{ row.reason }}</div>
                            <div v-if="row.notes" class="text-muted-foreground mt-1">
                                {{ row.notes }}
                            </div>
                        </td>
                        <td class="px-5 py-4">{{ row.item_count }}</td>
                        <td class="px-5 py-4">{{ row.created_by }}</td>
                        <td class="px-5 py-4">
                            <span
                                v-if="row.is_draft"
                                class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800"
                                >Draft</span
                            >
                            <template v-else>{{ row.completed_at }}</template>
                        </td>
                    </tr>
                    <tr v-if="!adjustments.data.length">
                        <td colspan="5" class="text-muted-foreground px-5 py-14 text-center">
                            Belum ada penyesuaian stok.
                        </td>
                    </tr>
                </tbody>
            </table>
            <div
                v-if="adjustments.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ adjustments.from }}–{{ adjustments.to }} dari
                    {{ adjustments.total }} data
                </p>
                <div v-if="adjustments.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in adjustments.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft v-if="link.label.includes('Previous')" class="size-4" />
                            <ChevronRight v-else-if="link.label.includes('Next')" class="size-4" />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft v-if="link.label.includes('Previous')" class="size-4" />
                            <ChevronRight v-else class="size-4" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>
    </main>
</template>
