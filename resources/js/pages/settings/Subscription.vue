<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Calendar, MonitorSmartphone, Receipt } from '@lucide/vue';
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

const tab = ref<'overview' | 'invoices'>('overview');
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

    <div class="app-page">
        <div>
            <h1 class="app-page-title">Langganan</h1>
            <p class="text-muted-foreground text-sm">
                Kelola langganan dan tagihan.
            </p>
        </div>

        <nav class="flex gap-1 border-b">
            <button
                type="button"
                class="cursor-pointer border-b-2 px-4 py-2.5 text-sm font-medium"
                :class="
                    tab === 'overview'
                        ? 'border-primary text-primary'
                        : 'text-muted-foreground hover:text-foreground border-transparent'
                "
                @click="tab = 'overview'"
            >
                Langganan
            </button>
            <button
                type="button"
                class="cursor-pointer border-b-2 px-4 py-2.5 text-sm font-medium"
                :class="
                    tab === 'invoices'
                        ? 'border-primary text-primary'
                        : 'text-muted-foreground hover:text-foreground border-transparent'
                "
                @click="tab = 'invoices'"
            >
                Tagihan
            </button>
        </nav>

        <div v-show="tab === 'overview'" class="space-y-6">
            <div class="grid gap-6 lg:grid-cols-2 lg:items-stretch">
                <div class="flex flex-col">
                    <h2 class="mb-2 text-sm font-semibold">Paket saat ini</h2>
                    <div class="app-card flex flex-1 flex-col p-5">
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div>
                                <h3
                                    class="flex items-center gap-2 text-xl font-bold"
                                >
                                    PrimaPOS
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="
                                            subscription.status === 'active'
                                                ? 'bg-primary/10 text-primary'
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
                                    <template v-else>—</template>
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
                        class="bg-primary/10 text-primary flex size-9 items-center justify-center rounded-lg"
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
                        class="bg-primary h-full rounded-full"
                        :style="{ width: `${usagePercent}%` }"
                    />
                </div>
                <p class="text-muted-foreground mt-2 text-sm">
                    {{ usagePercent }}% terpakai
                </p>
            </section>

            <section class="app-card p-5">
                <div
                    class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="bg-primary/10 text-primary flex size-9 items-center justify-center rounded-lg"
                        >
                            <Receipt class="size-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold">
                                Pembayaran berikutnya
                            </h3>
                            <p class="text-lg font-bold">
                                {{ subscription.renewal_price_formatted }}
                            </p>
                            <p
                                v-if="subscription.has_period_end"
                                class="text-muted-foreground text-xs"
                            >
                                <Calendar class="mr-1 inline size-3" />
                                {{ subscription.period_ends_at_display }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div v-show="tab === 'invoices'" class="app-card overflow-hidden">
            <div class="border-b px-5 py-4">
                <h2 class="font-semibold">Tagihan</h2>
                <p class="text-muted-foreground text-sm">
                    Riwayat pembayaran langganan.
                </p>
            </div>
            <div
                v-if="invoices.length === 0"
                class="text-muted-foreground px-5 py-8 text-sm"
            >
                Belum ada tagihan.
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
                                    v-if="invoice.status === 'pending'"
                                    variant="link"
                                    size="sm"
                                    as-child
                                >
                                    <Link :href="invoice.purchase_url"
                                        >Bayar</Link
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
