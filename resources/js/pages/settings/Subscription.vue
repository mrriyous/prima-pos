<script setup lang="ts">
import SettingsPageHeader from '@/components/layout/SettingsPageHeader.vue';
import { Head, Link } from '@inertiajs/vue3';
import { MonitorSmartphone, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import SubscriptionPurchaseDialog from '@/components/modal/SubscriptionPurchaseDialog.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    subscription: {
        status: string;
        seat_quantity: number;
        active_seats: number;
        price_per_seat: number;
        annual_price_per_seat: number;
        annual_discount_percent: number;
        billing_cycle: 'monthly' | 'yearly';
        billing_cycle_period: string;
        renewal_price_formatted: string;
        period_ends_at_display: string;
        has_period_end: boolean;
        status_label: string;
        cycle_labels: Record<
            'monthly' | 'yearly',
            { name: string; period: string; per: string }
        >;
        current_period_ends_at: string | null;
        trial_ends_at: string | null;
        can_prorate_seat_addition: boolean;
        permits_pos_operations: boolean;
    };
    minimumSeats: number;
    billing: {
        name: string;
        email: string | null;
        address: string | null;
    };
    invoices: {
        id: number;
        transaction_number: string;
        seat_quantity: number;
        seat_delta: number;
        purchase_type: 'activation' | 'seat_addition';
        billing_cycle: 'monthly' | 'yearly';
        description: string;
        price_formatted: string;
        status: string;
        status_label: string;
        created_at_display: string;
        purchase_url: string;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pengaturan', href: '/settings' },
            { title: 'Langganan', href: '/settings/subscription' },
        ],
    },
});

const purchaseOpen = ref(false);

const usagePercent = computed(() => {
    const limit = Math.max(props.subscription.seat_quantity, 1);
    return Math.min(
        100,
        Math.round((props.subscription.active_seats / limit) * 100),
    );
});
</script>

<template>
    <Head title="Langganan" />

    <div class="space-y-6">
        <SettingsPageHeader title="Langganan" description="Pantau masa aktif, kapasitas Mesin POS, dan pembayaran toko Anda." />

        <div class="space-y-6">
            <div class="grid gap-6 lg:grid-cols-[1.5fr_1fr] lg:items-stretch">
                <div class="flex flex-col">
                    <h2 class="mb-2 text-sm font-semibold">Paket saat ini</h2>
                    <div class="app-card flex flex-1 flex-col p-5 sm:p-6">
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div>
                                <h3
                                    class="flex flex-wrap items-center gap-3 text-2xl font-bold"
                                >
                                    PrimaPOS
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="
                                            subscription.status === 'active'
                                                ? 'border-brand/20 bg-brand/10 text-brand-dark border'
                                                : subscription.status ===
                                                    'trialing'
                                                  ? 'bg-amber-100 text-amber-900'
                                                  : 'bg-red-100 text-red-800'
                                        "
                                    >
                                        {{ subscription.status_label }}
                                    </span>
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    <template
                                        v-if="subscription.has_period_end"
                                    >
                                        Berlaku sampai
                                        {{
                                            subscription.period_ends_at_display
                                        }}
                                    </template>
                                    <template v-else>{{ subscription.status === 'active' ? 'Aktif tanpa batas waktu' : 'Belum ada periode berbayar' }}</template>
                                </p>
                            </div>
                            <p class="text-lg font-semibold">
                                {{ subscription.renewal_price_formatted }}
                                <span
                                    class="text-muted-foreground text-xs font-semibold"
                                >
                                    /
                                    {{ subscription.billing_cycle_period }}
                                </span>
                            </p>
                        </div>

                        <div class="mt-4 flex gap-8">
                            <div>
                                <p class="text-muted-foreground text-sm">
                                    Mesin POS
                                </p>
                                <p class="text-sm font-semibold">
                                    {{ subscription.seat_quantity }} POS
                                </p>
                            </div>
                            <div>
                                <p class="text-muted-foreground text-sm">
                                    Siklus Pembayaran
                                </p>
                                <p class="text-sm font-semibold">
                                    {{
                                        subscription.billing_cycle === 'yearly'
                                            ? 'Tahunan'
                                            : 'Bulanan'
                                    }}
                                </p>
                            </div>
                        </div>

                        <Button
                            class="mt-5 w-fit"
                            :disabled="
                                subscription.can_prorate_seat_addition &&
                                subscription.seat_quantity >= 100
                            "
                            @click="purchaseOpen = true"
                        >
                            {{
                                subscription.can_prorate_seat_addition
                                    ? 'Tambah Mesin POS'
                                    : 'Aktifkan langganan'
                            }}
                        </Button>
                    </div>
                </div>

                <div class="flex flex-col">
                    <h2 class="mb-2 text-sm font-semibold">Tagihan</h2>
                    <div class="app-card flex flex-1 flex-col p-5">
                        <dl class="space-y-3 text-sm">
                            <div>
                                <dt
                                    class="text-muted-foreground text-xs font-medium"
                                >
                                    Nama
                                </dt>
                                <dd class="mt-0.5 font-medium">
                                    {{ billing.name }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-muted-foreground text-xs font-medium"
                                >
                                    Email
                                </dt>
                                <dd class="mt-0.5">
                                    {{ billing.email || '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-muted-foreground text-xs font-medium"
                                >
                                    Alamat
                                </dt>
                                <dd class="mt-0.5">
                                    {{ billing.address || '—' }}
                                </dd>
                            </div>
                        </dl>
                        <Button
                            variant="outline"
                            size="sm"
                            class="mt-4 w-fit"
                            as-child
                        >
                            <Link href="/settings/business"
                                >Ubah data toko</Link
                            >
                        </Button>
                    </div>
                </div>
            </div>

            <section class="app-card p-5">
                <div class="mb-4 flex items-center gap-2">
                    <div
                        class="bg-brand/10 text-brand-dark flex size-9 items-center justify-center rounded-lg"
                    >
                        <MonitorSmartphone class="size-4" />
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold">Mesin POS</h3>
                        <p class="text-muted-foreground text-xs">
                            {{ subscription.active_seats }} dari
                            {{ subscription.seat_quantity }} mesin
                        </p>
                    </div>
                </div>
                <div class="bg-muted h-2.5 overflow-hidden rounded-full">
                    <div
                        class="bg-brand h-full rounded-full"
                        :style="{ width: `${usagePercent}%` }"
                    />
                </div>
                <p class="text-muted-foreground mt-2 text-sm">
                    {{ usagePercent }}% terpakai
                </p>
            </section>

            <section class="app-card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <Receipt class="mt-1 size-5 shrink-0 text-brand-dark" />
                    <div><h3 class="font-semibold">Pembayaran melalui transfer BCA</h3>
                    <p class="text-muted-foreground mt-1 text-sm leading-6">Buat tagihan, transfer sesuai nominal, lalu unggah bukti. Langganan diperbarui setelah pembayaran diverifikasi.</p></div>
                </div>
                <p class="shrink-0 text-sm text-muted-foreground">Tanpa pendebitan otomatis</p>
            </section>
        </div>

        <div class="app-card overflow-hidden">
            <div class="border-b px-5 py-4">
                <h2 class="font-semibold">Tagihan</h2>
                <p class="text-muted-foreground text-sm">
                    Tagihan dan status verifikasi pembayaran transfer BCA.
                </p>
            </div>
            <div
                v-if="invoices.length === 0"
                class="text-muted-foreground px-5 py-8 text-sm"
            >
                Belum ada tagihan. Pilih paket untuk membuat tagihan pertama Anda.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-muted-foreground border-b text-left">
                        <tr>
                            <th class="px-5 py-3 font-medium">Nomor</th>
                            <th class="px-5 py-3 font-medium">Tanggal</th>
                            <th class="px-5 py-3 font-medium">Keterangan</th>
                            <th class="px-5 py-3 font-medium">Jumlah</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in invoices"
                            :key="invoice.id"
                            class="border-b last:border-0"
                        >
                            <td class="px-5 py-3 font-medium">
                                {{ invoice.transaction_number }}
                            </td>
                            <td class="px-5 py-3">
                                {{ invoice.created_at_display }}
                            </td>
                            <td class="px-5 py-3">
                                {{ invoice.description }}
                            </td>
                            <td class="px-5 py-3">
                                {{ invoice.price_formatted }}
                            </td>
                            <td class="px-5 py-3">
                                {{ invoice.status_label }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                <Button
                                                                        variant="link"
                                    size="sm"
                                    as-child
                                >
                                    <Link :href="invoice.purchase_url"
                                        >
                                        {{ invoice.status_label === 'Menunggu pembayaran' ? 'Bayar' : 'Lihat detail' }}</Link
                                    >
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <SubscriptionPurchaseDialog
            v-model:open="purchaseOpen"
            :subscription="subscription"
            :minimum-seats="minimumSeats"
        />
    </div>
</template>
