<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { Button } from '@/components/ui/button';

type Campaign = { id: number; name: string; status: string; status_label: string; scheduled_at: string | null; creator: string; locations: string[]; product_count: number; counted_count: number };
defineProps<{ campaigns: { data: Campaign[]; links: Array<{ url: string | null; label: string; active: boolean }> } }>();
defineOptions({ layout: { breadcrumbs: [{ title: 'Inventory', href: '/inventory' }, { title: 'Stock Opname', href: '/inventory/stock-opnames' }] } });
</script>

<template>
    <Head title="Stock Opname" />
    <main class="app-page">
        <header class="app-page-header flex items-start justify-between gap-4">
            <div><h1 class="app-page-title">Stock Opname</h1><p class="text-muted-foreground mt-2">Buat campaign, tugaskan kasir, lalu review hasil per lokasi.</p></div>
            <Button as-child><Link href="/inventory/stock-opnames/create"><Plus class="size-4" />Buat Campaign</Link></Button>
        </header>
        <section class="app-card overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left"><tr><th class="px-5 py-3">Campaign</th><th class="px-5 py-3">Lokasi</th><th class="px-5 py-3">Progress</th><th class="px-5 py-3">Jadwal</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Pembuat</th></tr></thead>
                <tbody>
                    <tr v-for="row in campaigns.data" :key="row.id" class="border-t">
                        <td class="px-5 py-4 font-semibold"><Link class="hover:underline" :href="`/inventory/stock-opnames/${row.id}`">{{ row.name }}</Link></td>
                        <td class="px-5 py-4">{{ row.locations.join(', ') }}</td>
                        <td class="px-5 py-4">{{ row.counted_count }}/{{ row.product_count }} produk</td>
                        <td class="px-5 py-4">{{ row.scheduled_at || '—' }}</td>
                        <td class="px-5 py-4"><span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold">{{ row.status_label }}</span></td>
                        <td class="px-5 py-4">{{ row.creator }}</td>
                    </tr>
                    <tr v-if="!campaigns.data.length"><td colspan="6" class="text-muted-foreground px-5 py-14 text-center">Belum ada campaign Stock Opname.</td></tr>
                </tbody>
            </table>
        </section>
    </main>
</template>
