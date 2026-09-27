<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import { ArrowRight, CalendarClock, MonitorSmartphone, ReceiptText } from "@lucide/vue";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";

const props = defineProps<{
    purchase: {
        transaction_number: string;
        purchase_type: "activation" | "seat_addition";
        description: string;
        previous_seat_quantity: number;
        seat_quantity: number;
        seat_delta: number;
        billing_cycle: "monthly" | "yearly";
        billing_cycle_name: string;
        price_formatted: string;
        status: "pending" | "paid";
        status_label: string;
        proration_days: number | null;
        billing_period_days: number | null;
        billing_period_ends_at_display: string | null;
        payment_ready: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Pengaturan", href: "/settings" },
            { title: "Langganan", href: "/settings/subscription" },
            { title: "Pembelian" },
        ],
    },
});

const form = useForm<{ payment?: string }>({});

function pay(): void {
    form.post(`/settings/subscription/purchase/${props.purchase.transaction_number}/pay`);
}
</script>

<template>
    <Head title="Pembelian langganan" />

    <div class="app-page mx-auto w-full max-w-4xl">
        <div>
            <h1 class="app-page-title">Selesaikan pembelian</h1>
            <p class="text-muted-foreground mt-1 text-sm">
                Periksa rincian paket sebelum melanjutkan ke pembayaran.
            </p>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr] lg:items-start">
            <section class="app-card p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <div
                            class="bg-primary text-primary-foreground flex size-11 shrink-0 items-center justify-center rounded-lg"
                        >
                            <MonitorSmartphone class="size-5" />
                        </div>
                        <div>
                            <p class="text-primary text-sm font-semibold">Paket PrimaPOS</p>
                            <h2 class="mt-1 text-xl font-semibold">
                                {{ purchase.seat_quantity }} Mesin POS
                            </h2>
                            <p class="text-muted-foreground mt-1 text-sm">
                                {{
                                    purchase.purchase_type === "seat_addition"
                                        ? `${purchase.seat_delta} mesin ditambahkan`
                                        : "Aktivasi langganan baru"
                                }}
                            </p>
                        </div>
                    </div>
                    <span class="rounded-full border px-3 py-1 text-xs font-semibold">{{
                        purchase.billing_cycle_name
                    }}</span>
                </div>

                <dl class="mt-6 space-y-4 border-t pt-5 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Nomor transaksi</dt>
                        <dd class="font-medium tabular-nums">{{ purchase.transaction_number }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Kapasitas baru</dt>
                        <dd class="font-medium">{{ purchase.seat_quantity }} Mesin POS</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Siklus pembayaran</dt>
                        <dd class="font-medium">{{ purchase.billing_cycle_name }}</dd>
                    </div>
                    <div
                        v-if="purchase.purchase_type === 'seat_addition'"
                        class="flex justify-between gap-4"
                    >
                        <dt class="text-muted-foreground">Sisa periode</dt>
                        <dd class="font-medium">
                            {{ purchase.proration_days }} dari
                            {{ purchase.billing_period_days }} hari
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="purchase.purchase_type === 'seat_addition'"
                    class="mt-5 flex gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950"
                >
                    <CalendarClock class="mt-0.5 size-4 shrink-0" />
                    <p>
                        Penambahan dihitung prorata sampai
                        <strong>{{ purchase.billing_period_ends_at_display }}</strong
                        >. Tanggal perpanjangan paket tidak berubah.
                    </p>
                </div>
            </section>

            <section class="app-card p-5 sm:p-6">
                <div class="flex items-center gap-2">
                    <ReceiptText class="text-primary size-5" />
                    <h2 class="font-semibold">Ringkasan pembayaran</h2>
                </div>
                <div class="mt-5 flex items-end justify-between gap-4 border-y py-5">
                    <div>
                        <p class="font-semibold">Bayar sekarang</p>
                        <p class="text-muted-foreground mt-1 text-xs">{{ purchase.description }}</p>
                    </div>
                    <p class="text-2xl font-bold tabular-nums">{{ purchase.price_formatted }}</p>
                </div>

                <InputError :message="form.errors.payment" />

                <template v-if="purchase.status === 'pending'">
                    <Button class="mt-5 w-full" size="lg" :disabled="form.processing" @click="pay">
                        {{
                            form.processing
                                ? "Membuka pembayaran…"
                                : purchase.payment_ready
                                  ? "Lanjutkan pembayaran"
                                  : "Lanjut ke pembayaran"
                        }}
                        <ArrowRight v-if="!form.processing" />
                    </Button>
                    <p class="text-muted-foreground mt-3 text-center text-xs">
                        Pembayaran diproses dengan aman melalui Mayar.
                    </p>
                </template>
                <div
                    v-else
                    class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-900"
                >
                    Pembayaran ini sudah lunas.
                </div>
            </section>
        </div>
    </div>
</template>
