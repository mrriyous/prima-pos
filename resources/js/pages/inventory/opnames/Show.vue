<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';

type Item = { id: number; product: string; sku: string; snapshot: number; expected: number; intervening: number; count_status: string; counted: number | null; adjustment: number | null; reason: string | null; counter: string | null };
type Run = { id: number; location_id: number; name: string; status: string; snapshot_at: string | null; posted_at: string | null; assignments: Array<{ id: number; cashier: string; round: number; status: string; item_count: number; counted_count: number }> };
type Campaign = { id: number; name: string; notes: string | null; status: string; status_label: string; scheduled_at: string | null; creator: { name: string }; audit_logs: Array<{ id: number; action: string; created_at: string; actor: { name: string } }> };
type Cashier = { id: number; name: string; location_ids: number[] };
type ReviewPage = { data: Item[]; links: Array<{ url: string | null; label: string; active: boolean }>; from: number | null; to: number | null; total: number };
const props = defineProps<{ campaign: Campaign; locationRuns: Run[]; activeLocationRunId: number | null; reviewItems: ReviewPage | null; cashiers: Cashier[] }>();
const activeRun = ref(props.activeLocationRunId || 0);
const run = computed(() => props.locationRuns.find((item) => item.id === activeRun.value));
const selected = ref<number[]>([]);
const recount = useForm({ item_ids: [] as number[], cashier_id: '' });
function toggle(id: number): void { const index = selected.value.indexOf(id); index < 0 ? selected.value.push(id) : selected.value.splice(index, 1); }
function requestRecount(): void { if (!run.value) return; recount.item_ids = selected.value; recount.post(`/inventory/stock-opname-locations/${run.value.id}/recount`, { onSuccess: () => selected.value = [] }); }
function approve(): void { if (run.value) router.post(`/inventory/stock-opname-locations/${run.value.id}/approve`); }
function cancelLocation(): void { if (run.value && confirm(`Batalkan proses Stock Opname di ${run.value.name}?`)) router.post(`/inventory/stock-opname-locations/${run.value.id}/cancel`); }
function reassign(assignmentId: number, cashierId: string): void { if (cashierId) router.post(`/inventory/stock-opname-assignments/${assignmentId}/reassign`, { cashier_id: Number(cashierId) }); }
function openRun(id: number): void { router.get(`/inventory/stock-opnames/${props.campaign.id}`, { location_run: id }, { replace: true }); }
function cashiersFor(locationId: number): Cashier[] { return props.cashiers.filter((item) => item.location_ids.includes(locationId)); }
function publish(): void { router.post(`/inventory/stock-opnames/${props.campaign.id}/publish`); }
function cancel(): void { if (confirm('Batalkan campaign Stock Opname ini?')) router.post(`/inventory/stock-opnames/${props.campaign.id}/cancel`); }
const qty = (value: number | null) => value === null ? '—' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);
defineOptions({ layout: { breadcrumbs: [{ title: 'Inventory', href: '/inventory' }, { title: 'Stock Opname', href: '/inventory/stock-opnames' }, { title: 'Detail', href: '#' }] } });
</script>

<template>
    <Head :title="campaign.name" />
    <main class="app-page">
        <header class="app-page-header flex flex-wrap items-start justify-between gap-4"><div><h1 class="app-page-title">{{ campaign.name }}</h1><p class="text-muted-foreground mt-2">{{ campaign.notes || 'Tanpa instruksi tambahan' }} · {{ campaign.status_label }}</p></div><div class="flex gap-2"><Button v-if="campaign.status === 'draft'" variant="outline" as-child><Link :href="`/inventory/stock-opnames/${campaign.id}/edit`">Edit Campaign</Link></Button><Button v-if="campaign.status === 'draft'" @click="publish">Publikasikan</Button><Button v-if="!['completed','cancelled'].includes(campaign.status)" variant="destructive" @click="cancel">Batalkan</Button></div></header>
        <section v-if="locationRuns.length" class="space-y-4">
            <div class="flex flex-wrap gap-2"><Button v-for="location in locationRuns" :key="location.id" :variant="location.id === activeRun ? 'default' : 'outline'" @click="openRun(location.id)">{{ location.name }} · {{ location.status }}</Button></div>
            <template v-if="run">
                <section class="app-card p-5"><h2 class="font-semibold">Penugasan</h2><div class="mt-3 grid gap-3 md:grid-cols-3"><div v-for="assignment in run.assignments" :key="assignment.id" class="rounded-lg border p-3"><p class="font-medium">{{ assignment.cashier }} · Putaran {{ assignment.round }}</p><p class="text-muted-foreground mt-1 text-sm">{{ assignment.counted_count }}/{{ assignment.item_count }} selesai · {{ assignment.status }}</p><select v-if="['assigned','in_progress'].includes(assignment.status)" class="border-input mt-2 w-full rounded border bg-background px-2 py-1 text-sm" value="" @change="reassign(assignment.id, ($event.target as HTMLSelectElement).value)"><option value="">Alihkan ke kasir…</option><option v-for="cashier in cashiersFor(run.location_id)" :key="cashier.id" :value="cashier.id">{{ cashier.name }}</option></select></div></div></section>
                <section class="app-card overflow-auto"><table class="min-w-[1050px] w-full text-sm"><thead class="bg-muted/50 text-left"><tr><th class="px-4 py-3"></th><th class="px-4 py-3">Produk</th><th class="px-4 py-3 text-right">Snapshot</th><th class="px-4 py-3 text-right">Pergerakan</th><th class="px-4 py-3 text-right">Ekspektasi</th><th class="px-4 py-3 text-right">Fisik</th><th class="px-4 py-3 text-right">Penyesuaian</th><th class="px-4 py-3">Status</th></tr></thead><tbody><tr v-for="item in reviewItems?.data || []" :key="item.id" class="border-t"><td class="px-4 py-3"><input v-if="run.status === 'pending_review'" type="checkbox" :checked="selected.includes(item.id)" @change="toggle(item.id)" /></td><td class="px-4 py-3"><p class="font-medium">{{ item.product }}</p><p class="text-muted-foreground">{{ item.sku }}<span v-if="item.counter"> · {{ item.counter }}</span></p></td><td class="px-4 py-3 text-right">{{ qty(item.snapshot) }}</td><td class="px-4 py-3 text-right">{{ qty(item.intervening) }}</td><td class="px-4 py-3 text-right">{{ qty(item.expected) }}</td><td class="px-4 py-3 text-right">{{ qty(item.counted) }}</td><td class="px-4 py-3 text-right">{{ item.adjustment !== null && item.adjustment > 0 ? '+' : '' }}{{ qty(item.adjustment) }}</td><td class="px-4 py-3">{{ item.count_status }}<p v-if="item.reason" class="text-muted-foreground">{{ item.reason }}</p></td></tr></tbody></table></section>
                <div v-if="reviewItems && reviewItems.total" class="flex items-center justify-between text-sm"><span class="text-muted-foreground">Menampilkan {{ reviewItems.from }}–{{ reviewItems.to }} dari {{ reviewItems.total }} produk</span><div class="flex gap-1"><Button v-for="link in reviewItems.links" :key="link.label" :disabled="!link.url" :variant="link.active ? 'default' : 'outline'" size="sm" @click="link.url && router.get(link.url)"><span v-html="link.label" /></Button></div></div>
                <div v-if="run.status === 'pending_review'" class="flex flex-wrap justify-end gap-2"><select v-model="recount.cashier_id" class="border-input rounded-md border bg-background px-3"><option value="">Pilih kasir recount</option><option v-for="cashier in cashiers" :key="cashier.id" :value="cashier.id">{{ cashier.name }}</option></select><Button variant="outline" :disabled="!selected.length || !recount.cashier_id" @click="requestRecount">Minta Recount</Button><Button @click="approve">Setujui & Posting</Button></div>
                <div v-if="!['completed','cancelled'].includes(run.status)" class="mt-2 flex justify-end"><Button variant="destructive" @click="cancelLocation">Batalkan Lokasi</Button></div>
            </template>
        </section>
        <section v-else class="app-card p-8 text-center"><p class="text-muted-foreground">Campaign belum dipublikasikan. Produk dan penugasan akan dibekukan saat dipublikasikan.</p></section>
        <section class="app-card mt-5 p-5"><h2 class="font-semibold">Riwayat & Audit</h2><div class="mt-3 space-y-2"><div v-for="log in campaign.audit_logs" :key="log.id" class="flex justify-between border-b py-2 text-sm"><span>{{ log.action }} · {{ log.actor.name }}</span><span class="text-muted-foreground">{{ log.created_at }}</span></div><p v-if="!campaign.audit_logs.length" class="text-muted-foreground text-sm">Belum ada aktivitas.</p></div></section>
    </main>
</template>
