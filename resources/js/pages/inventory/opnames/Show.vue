<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { confirmDialog } from '@/composables/useConfirmDialog';

type Item = {
    id: number;
    product: string;
    sku: string;
    count_status: string;
    count_status_label: string;
    adjustment: number | null;
    snapshot_label: string;
    intervening_label: string;
    expected_label: string;
    counted_label: string | null;
    adjustment_label: string | null;
    reason: string | null;
    counter: string | null;
};
type Assignment = {
    id: number;
    cashier: string;
    round: number;
    status: string;
    status_label: string;
    can_reassign: boolean;
    item_count: number;
    counted_count: number;
};
type Run = {
    id: number;
    location_id: number;
    name: string;
    status: string;
    status_label: string;
    posted_at_label: string | null;
    assignments: Assignment[];
};
type Campaign = {
    id: number;
    number: string;
    name: string;
    notes: string | null;
    status: string;
    status_label: string;
    scheduled_at_label: string | null;
    created_at_label: string;
    creator: { name: string };
    audit_logs: Array<{
        id: number;
        action_label: string;
        created_at_label: string;
        actor: { name: string };
    }>;
};
type Cashier = { id: number; name: string; location_ids: number[] };
type ReviewPage = {
    data: Item[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    from: number | null;
    to: number | null;
    total: number;
};

const props = defineProps<{
    campaign: Campaign;
    locationRuns: Run[];
    activeLocationRunId: number | null;
    reviewItems: ReviewPage | null;
    cashiers: Cashier[];
}>();

const activeRun = ref(props.activeLocationRunId || 0);
const run = computed(() =>
    props.locationRuns.find((item) => item.id === activeRun.value),
);
const isDraft = computed(() => props.campaign.status === 'draft');
const isOpen = computed(
    () => !['completed', 'cancelled'].includes(props.campaign.status),
);
const runIsOpen = computed(
    () => !!run.value && !['completed', 'cancelled'].includes(run.value.status),
);
const canReview = computed(() => run.value?.status === 'pending_review');
const recountCashierOptions = computed(() =>
    props.cashiers.map((cashier) => ({
        value: String(cashier.id),
        label: cashier.name,
    })),
);

const selected = ref<number[]>([]);
const recount = useForm({ item_ids: [] as number[], cashier_id: '' });

function toggle(id: number, checked: boolean): void {
    selected.value = checked
        ? [...selected.value, id]
        : selected.value.filter((itemId) => itemId !== id);
}

function cashierOptionsFor(locationId: number) {
    return props.cashiers
        .filter((cashier) => cashier.location_ids.includes(locationId))
        .map((cashier) => ({ value: String(cashier.id), label: cashier.name }));
}

function openRun(id: number): void {
    router.get(
        `/inventory/stock-opnames/${props.campaign.number}`,
        { location_run: id },
        { replace: true },
    );
}

function publish(): void {
    router.post(`/inventory/stock-opnames/${props.campaign.number}/publish`);
}

async function cancelCampaign(): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Batalkan campaign Stock Opname?',
        description:
            'Penghitungan di semua lokasi dihentikan. Stok yang sudah diposting tidak berubah.',
        confirmLabel: 'Batalkan campaign',
        cancelLabel: 'Kembali',
        variant: 'destructive',
    });
    if (confirmed) {
        router.post(`/inventory/stock-opnames/${props.campaign.number}/cancel`);
    }
}

async function cancelLocation(): Promise<void> {
    if (!run.value) return;
    const confirmed = await confirmDialog({
        title: 'Batalkan Stock Opname lokasi ini?',
        description: 'Penghitungan di lokasi ini dihentikan tanpa mengubah stok.',
        confirmLabel: 'Batalkan lokasi',
        cancelLabel: 'Kembali',
        variant: 'destructive',
    });
    if (confirmed) {
        router.post(
            `/inventory/stock-opname-locations/${run.value.id}/cancel`,
        );
    }
}

async function approve(): Promise<void> {
    if (!run.value) return;
    const confirmed = await confirmDialog({
        title: 'Setujui dan posting stok?',
        description:
            'Stok disesuaikan dengan hasil hitung. Stok bertambah dinilai menggunakan modal barang tercatat (atau modal katalog saat stok kosong), tanpa tambahan pengiriman. Stok berkurang mengikuti metode HPP yang berlaku. Langkah ini tidak bisa dibatalkan.',
        confirmLabel: 'Setujui & Posting',
        cancelLabel: 'Kembali',
        variant: 'default',
    });
    if (confirmed) {
        router.post(
            `/inventory/stock-opname-locations/${run.value.id}/approve`,
        );
    }
}

function requestRecount(): void {
    if (!run.value) return;
    recount.item_ids = selected.value;
    recount.post(`/inventory/stock-opname-locations/${run.value.id}/recount`, {
        onSuccess: () => {
            selected.value = [];
        },
    });
}

function reassign(assignmentId: number, cashierId: string): void {
    if (!cashierId) return;
    router.post(`/inventory/stock-opname-assignments/${assignmentId}/reassign`, {
        cashier_id: Number(cashierId),
    });
}

function adjustmentClass(value: number | null): string {
    if (value === null || value === 0) return 'text-muted-foreground';
    return value > 0 ? 'text-emerald-700' : 'text-red-600';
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

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}

defineOptions({
    layout: (pageProps: { campaign: Campaign }) => ({
        breadcrumbs: [
            { title: 'Stok', href: '/inventory' },
            { title: 'Stock Opname', href: '/inventory/stock-opnames' },
            { title: pageProps.campaign.number },
        ],
    }),
});
</script>

<template>
    <Head :title="campaign.number" />
    <main class="app-page">
        <header
            class="app-page-header gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="app-page-title">{{ campaign.number }}</h1>
                    <span
                        class="rounded-full border px-2.5 py-1 text-xs font-semibold"
                        :class="statusClass(campaign.status)"
                    >
                        {{ campaign.status_label }}
                    </span>
                </div>
                <p class="text-muted-foreground mt-1">{{ campaign.name }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="isDraft" variant="outline" as-child>
                    <Link :href="`/inventory/stock-opnames/${campaign.number}/edit`">
                        Edit Campaign
                    </Link>
                </Button>
                <Button v-if="isDraft" type="button" @click="publish">
                    Publikasikan
                </Button>
                <Button
                    v-if="isOpen"
                    type="button"
                    variant="outline"
                    class="border-destructive/40 text-destructive"
                    @click="cancelCampaign"
                >
                    Batalkan Campaign
                </Button>
            </div>
        </header>

        <section class="app-card">
            <dl
                class="app-card-body grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                <div>
                    <dt class="text-muted-foreground">Jadwal</dt>
                    <dd class="mt-1 font-medium">
                        {{ campaign.scheduled_at_label ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Lokasi</dt>
                    <dd class="mt-1 font-medium">
                        <template v-if="locationRuns.length">
                            {{ locationRuns.length }} lokasi
                        </template>
                        <template v-else>—</template>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Dibuat oleh</dt>
                    <dd class="mt-1 font-medium">{{ campaign.creator.name }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Waktu Dibuat</dt>
                    <dd class="mt-1 font-medium">
                        {{ campaign.created_at_label }}
                    </dd>
                </div>
                <div class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-muted-foreground">Instruksi</dt>
                    <dd class="mt-1 font-medium whitespace-pre-wrap">
                        {{ campaign.notes || 'Tanpa instruksi tambahan' }}
                    </dd>
                </div>
            </dl>
        </section>

        <template v-if="locationRuns.length">
            <nav
                v-if="locationRuns.length > 1"
                class="flex flex-wrap gap-2"
                aria-label="Lokasi Stock Opname"
            >
                <Button
                    v-for="location in locationRuns"
                    :key="location.id"
                    type="button"
                    :variant="location.id === activeRun ? 'default' : 'outline'"
                    @click="openRun(location.id)"
                >
                    {{ location.name }}
                    <span class="text-xs opacity-80">
                        {{ location.status_label }}
                    </span>
                </Button>
            </nav>

            <template v-if="run">
                <section class="app-card overflow-hidden">
                    <div
                        class="app-card-header flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-semibold">{{ run.name }}</h2>
                                <span
                                    class="rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                    :class="statusClass(run.status)"
                                >
                                    {{ run.status_label }}
                                </span>
                            </div>
                            <p
                                v-if="run.posted_at_label"
                                class="text-muted-foreground mt-1 text-sm"
                            >
                                Stok diposting {{ run.posted_at_label }}
                            </p>
                        </div>
                        <Button
                            v-if="runIsOpen"
                            type="button"
                            variant="outline"
                            class="border-destructive/40 text-destructive"
                            @click="cancelLocation"
                        >
                            Batalkan Lokasi
                        </Button>
                    </div>
                    <div class="app-card-body">
                        <h3 class="text-sm font-semibold">Penugasan</h3>
                        <div
                            class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
                        >
                            <div
                                v-for="assignment in run.assignments"
                                :key="assignment.id"
                                class="rounded-lg border p-4"
                            >
                                <p class="font-medium">
                                    {{ assignment.cashier }}
                                </p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Putaran {{ assignment.round }} ·
                                    {{ assignment.status_label }}
                                </p>
                                <p class="mt-1 text-sm tabular-nums">
                                    {{ assignment.counted_count }} /
                                    {{ assignment.item_count }} produk dihitung
                                </p>
                                <CustomSelect
                                    v-if="assignment.can_reassign"
                                    class="mt-3"
                                    model-value=""
                                    placeholder="Alihkan ke kasir…"
                                    :options="cashierOptionsFor(run.location_id)"
                                    @update:model-value="
                                        reassign(assignment.id, $event)
                                    "
                                />
                            </div>
                        </div>
                    </div>
                </section>

                <section class="app-card overflow-hidden">
                    <div class="app-card-header">
                        <h2 class="font-semibold">Hasil Hitung</h2>
                        <p
                            v-if="reviewItems"
                            class="text-muted-foreground mt-1 text-sm"
                        >
                            {{ reviewItems.total }} produk
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-240 text-sm">
                            <thead class="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th v-if="canReview" class="w-12 px-5 py-3">
                                        <span class="sr-only">Pilih</span>
                                    </th>
                                    <th
                                        class="px-5 py-3 text-left font-medium"
                                    >
                                        Produk
                                    </th>
                                    <th
                                        class="w-28 px-4 py-3 text-right font-medium"
                                    >
                                        Snapshot
                                    </th>
                                    <th
                                        class="w-28 px-4 py-3 text-right font-medium"
                                    >
                                        Pergerakan
                                    </th>
                                    <th
                                        class="w-28 px-4 py-3 text-right font-medium"
                                    >
                                        Ekspektasi
                                    </th>
                                    <th
                                        class="w-28 px-4 py-3 text-right font-medium"
                                    >
                                        Fisik
                                    </th>
                                    <th
                                        class="w-32 px-4 py-3 text-right font-medium"
                                    >
                                        Penyesuaian
                                    </th>
                                    <th
                                        class="w-40 px-5 py-3 text-left font-medium"
                                    >
                                        Status
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in reviewItems?.data ?? []"
                                    :key="item.id"
                                    class="border-t"
                                >
                                    <td v-if="canReview" class="px-5 py-3">
                                        <Checkbox
                                            :model-value="
                                                selected.includes(item.id)
                                            "
                                            :aria-label="`Pilih ${item.product}`"
                                            @update:model-value="
                                                toggle(item.id, $event === true)
                                            "
                                        />
                                    </td>
                                    <td class="px-5 py-3">
                                        <p class="font-semibold">
                                            {{ item.product }}
                                        </p>
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ item.sku }}
                                        </p>
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right tabular-nums"
                                    >
                                        {{ item.snapshot_label }}
                                    </td>
                                    <td
                                        class="text-muted-foreground px-4 py-3 text-right tabular-nums"
                                    >
                                        {{ item.intervening_label }}
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right tabular-nums"
                                    >
                                        {{ item.expected_label }}
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right font-medium tabular-nums"
                                    >
                                        {{ item.counted_label ?? '—' }}
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right font-semibold tabular-nums"
                                        :class="adjustmentClass(item.adjustment)"
                                    >
                                        {{ item.adjustment_label ?? '—' }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <p class="font-medium">
                                            {{ item.count_status_label }}
                                        </p>
                                        <p
                                            v-if="item.counter"
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ item.counter }}
                                        </p>
                                        <p
                                            v-if="item.reason"
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ item.reason }}
                                        </p>
                                    </td>
                                </tr>
                                <tr v-if="!reviewItems?.data.length">
                                    <td
                                        :colspan="canReview ? 8 : 7"
                                        class="text-muted-foreground px-5 py-14 text-center"
                                    >
                                        Belum ada produk di lokasi ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        v-if="reviewItems && reviewItems.total"
                        class="flex flex-col gap-3 border-t px-5 py-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p class="text-muted-foreground text-sm">
                            Menampilkan {{ reviewItems.from }}–{{
                                reviewItems.to
                            }}
                            dari {{ reviewItems.total }} produk
                        </p>
                        <div
                            v-if="reviewItems.links.length > 3"
                            class="flex gap-1"
                        >
                            <Button
                                v-for="link in reviewItems.links"
                                :key="link.label"
                                as-child
                                variant="outline"
                                size="icon"
                                :disabled="!link.url"
                                :class="
                                    link.active && 'border-primary text-primary'
                                "
                            >
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                >
                                    <ChevronLeft
                                        v-if="isPrevLink(link.label)"
                                        class="size-4"
                                    />
                                    <ChevronRight
                                        v-else-if="isNextLink(link.label)"
                                        class="size-4"
                                    />
                                    <span v-else v-html="link.label" />
                                </Link>
                                <span v-else>
                                    <ChevronLeft
                                        v-if="isPrevLink(link.label)"
                                        class="size-4"
                                    />
                                    <ChevronRight v-else class="size-4" />
                                </span>
                            </Button>
                        </div>
                    </div>
                    <div
                        v-if="canReview"
                        class="flex flex-col gap-3 border-t px-5 py-4 sm:flex-row sm:items-center sm:justify-end"
                    >
                        <CustomSelect
                            v-model="recount.cashier_id"
                            class="sm:w-64"
                            placeholder="Pilih kasir recount"
                            :options="recountCashierOptions"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="
                                !selected.length ||
                                !recount.cashier_id ||
                                recount.processing
                            "
                            @click="requestRecount"
                        >
                            Minta Recount
                        </Button>
                        <Button type="button" @click="approve">
                            Setujui & Posting
                        </Button>
                    </div>
                </section>
            </template>
        </template>
        <section v-else class="app-card">
            <p class="app-card-body text-muted-foreground py-12 text-center">
                Campaign belum dipublikasikan. Produk dan penugasan akan
                dibekukan saat dipublikasikan.
            </p>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-header">
                <h2 class="font-semibold">Riwayat & Audit</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">
                                Aktivitas
                            </th>
                            <th class="px-5 py-3 text-left font-medium">
                                Oleh
                            </th>
                            <th class="w-44 px-5 py-3 text-left font-medium">
                                Waktu
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="log in campaign.audit_logs"
                            :key="log.id"
                            class="border-t"
                        >
                            <td class="px-5 py-3 font-medium">
                                {{ log.action_label }}
                            </td>
                            <td class="px-5 py-3">{{ log.actor.name }}</td>
                            <td
                                class="text-muted-foreground px-5 py-3 whitespace-nowrap"
                            >
                                {{ log.created_at_label }}
                            </td>
                        </tr>
                        <tr v-if="!campaign.audit_logs.length">
                            <td
                                colspan="3"
                                class="text-muted-foreground px-5 py-10 text-center"
                            >
                                Belum ada aktivitas.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
