<script setup lang="ts">
import SettingsPageHeader from '@/components/layout/SettingsPageHeader.vue';
import { Head, useForm } from "@inertiajs/vue3";
import { CalendarClock, MonitorSmartphone, ReceiptText, CheckCircle2, Landmark } from "@lucide/vue";
import InputError from "@/components/form/InputError.vue";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Button } from "@/components/ui/button";

const props = defineProps<{
    bank: { name: string; account_number: string; account_holder: string };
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
        payment_status: string | null;
        sender_name: string | null;
        review_note: string | null;
        proof_url: string | null;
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

const form = useForm<{ sender_name: string; proof: File | null; payment?: string }>({ sender_name: props.purchase.sender_name ?? "", proof: null });

function selectProof(event: Event): void {
    form.proof = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function pay(): void {
    form.post(`/settings/subscription/purchase/${props.purchase.transaction_number}/pay`);
}
</script>

<template>
    <Head title="Pembelian langganan" />

    <div class="space-y-6">
        <SettingsPageHeader title="Selesaikan pembelian" description="Transfer ke rekening BCA, lalu kirim bukti untuk diverifikasi." />

        <div class="grid gap-6 lg:grid-cols-[0.9fr_1.1fr] lg:items-start">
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

                <div v-if="purchase.status === 'paid'" class="mt-5 flex gap-3 rounded-lg border border-brand/20 bg-brand/5 p-4 text-sm text-brand-dark">
                    <CheckCircle2 class="size-5 shrink-0" />
                    <div><p class="font-semibold">Pembayaran sudah diverifikasi</p><p class="mt-1">Paket Anda telah diperbarui.</p></div>
                </div>
                <template v-else>
                    <div class="mt-5 rounded-lg border bg-muted/30 p-4">
                        <div class="flex items-center gap-2 font-semibold"><Landmark class="size-4 text-brand-dark" />Transfer bank {{ bank.name }}</div>
                        <p class="mt-3 text-2xl font-semibold tracking-wide tabular-nums select-all">{{ bank.account_number }}</p>
                        <p class="mt-1 text-sm">a.n. {{ bank.account_holder }}</p>
                        <p class="text-muted-foreground mt-3 text-sm leading-6">Transfer tepat sebesar {{ purchase.price_formatted }}. Cantumkan nomor tagihan pada berita transfer jika tersedia. Tidak ada pendebitan otomatis.</p>
                    </div>
                    <div v-if="purchase.payment_status === 'under_review'" role="status" class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                        <p class="font-semibold">Bukti terkirim, menunggu verifikasi</p>
                        <p class="mt-1 leading-6">Kami akan mencocokkan transfer atas nama {{ purchase.sender_name }} dengan mutasi rekening. Jangan transfer ulang untuk tagihan ini. Paket diperbarui setelah pembayaran disetujui.</p>
                    </div>
                    <form v-else class="app-form-stack mt-5" @submit.prevent="pay">
                        <div v-if="purchase.payment_status === 'rejected'" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                            <p class="font-semibold">Bukti perlu diperbaiki</p><p class="mt-1">{{ purchase.review_note }}</p>
                            <p class="mt-2">Periksa transfer yang sudah dilakukan sebelum mengirim bukti pengganti.</p>
                        </div>
                        <div class="app-form-field">
                            <Label for="sender-name" required>Nama pemilik rekening pengirim</Label>
                            <Input id="sender-name" v-model="form.sender_name" maxlength="150" autocomplete="name" required />
                            <InputError :message="form.errors.sender_name" />
                        </div>
                        <div class="app-form-field">
                            <Label for="transfer-proof" required>Bukti transfer</Label>
                            <Input id="transfer-proof" type="file" accept="image/jpeg,image/png,application/pdf" required @change="selectProof" />
                            <p class="text-muted-foreground text-xs">JPG, PNG, atau PDF. Maksimal 5 MB. Pastikan nominal dan rekening tujuan terlihat.</p>
                            <InputError :message="form.errors.proof" />
                        </div>
                        <Button type="submit" size="lg" class="w-full" :disabled="form.processing">{{ form.processing ? 'Mengirim bukti…' : 'Kirim bukti transfer' }}</Button>
                    </form>
                </template>
                <a v-if="purchase.proof_url" :href="purchase.proof_url" class="mt-4 inline-block text-sm font-medium text-brand-dark underline underline-offset-4">Unduh bukti transfer</a>

            </section>
        </div>
    </div>
</template>
