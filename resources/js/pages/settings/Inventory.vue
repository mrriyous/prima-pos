<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import SettingsPageHeader from '@/components/layout/SettingsPageHeader.vue';
import InputError from '@/components/form/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import { Check, Info } from '@lucide/vue';
import { computed, watch } from 'vue';

const props = defineProps<{ method: 'mav' | 'fifo'; history: Array<{ id: number; method_label: string; effective_at_label: string }> }>();
const form = useForm({ method: props.method });
const methods = [
    { value: 'mav', label: 'Rata-rata bergerak', abbreviation: 'MAV', description: 'HPP dihitung dari rata-rata nilai stok yang tersedia. Rata-rata diperbarui setiap ada stok masuk.' },
    { value: 'fifo', label: 'Masuk pertama, keluar pertama', abbreviation: 'FIFO', description: 'HPP menggunakan nilai tercatat dari penerimaan terlama yang masih tersedia, lalu berlanjut ke penerimaan berikutnya.' },
];
const currentMethod = computed(() => methods.find(method => method.value === props.method)!);
const selectedMethod = computed(() => methods.find(method => method.value === form.method)!);
const hasChanges = computed(() => form.method !== props.method);
watch(() => props.method, method => {
    form.defaults({ method });
    form.reset();
});
defineOptions({ layout: { breadcrumbs: [
    { title: 'Pengaturan', href: '/settings' },
    { title: 'Persediaan', href: '/settings/inventory' },
] } });
</script>

<template>
    <Head title="Pengaturan Persediaan" />
    <div class="space-y-6">
        <SettingsPageHeader title="Persediaan" description="Atur cara nilai stok dan harga pokok penjualan dihitung untuk bisnis Anda." />
        <form class="app-card divide-y" @submit.prevent="form.patch('/settings/inventory', { preserveScroll: true })">
            <section class="app-card-body grid gap-6 lg:grid-cols-[240px_minmax(0,1fr)] lg:gap-10">
                <div>
                    <h2 class="font-semibold">Metode HPP</h2>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">Harga pokok penjualan (HPP) adalah nilai stok yang digunakan untuk menghitung laba penjualan.</p>
                    <div class="mt-5 border-l-2 border-brand pl-3">
                        <p class="text-xs text-muted-foreground">Metode aktif · Semua lokasi</p>
                        <p class="mt-1 text-sm font-semibold text-brand-dark">{{ currentMethod.label }} ({{ currentMethod.abbreviation }})</p>
                    </div>
                </div>
                <div class="space-y-5">
                    <fieldset :disabled="form.processing" :aria-invalid="!!form.errors.method" aria-describedby="method-help method-error">
                        <legend class="mb-3 text-sm font-medium">Pilih metode perhitungan</legend>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label v-for="method in methods" :key="method.value" class="relative flex cursor-pointer">
                                <input v-model="form.method" type="radio" name="costing-method" :value="method.value" class="peer sr-only" />
                                <span class="flex w-full flex-col rounded-xl border p-5 transition-colors peer-checked:border-brand peer-checked:bg-brand/5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand peer-disabled:cursor-wait">
                                    <span class="flex items-center justify-between gap-3">
                                        <span class="text-base font-semibold">{{ method.abbreviation }}</span>
                                        <span class="flex size-5 items-center justify-center rounded-full border" :class="form.method === method.value ? 'border-brand bg-brand text-white' : 'border-input'">
                                            <Check v-if="form.method === method.value" class="size-3.5" aria-hidden="true" />
                                        </span>
                                    </span>
                                    <span class="mt-3 text-sm font-medium">{{ method.label }}</span>
                                    <span class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ method.description }}</span>
                                </span>
                            </label>
                        </div>
                        <InputError id="method-error" :message="form.errors.method" />
                    </fieldset>
                    <div id="method-help" class="flex gap-3 rounded-lg bg-muted/50 p-4">
                        <Info class="mt-0.5 size-4 shrink-0 text-brand-dark" aria-hidden="true" />
                        <div class="text-sm leading-relaxed">
                            <p class="font-medium">Berlaku untuk perhitungan berikutnya</p>
                            <p class="mt-1 text-muted-foreground">Anda dapat mengubah metode kapan saja. HPP transaksi yang sudah diproses tidak dihitung ulang. Nilai stok dan riwayat penerimaan tetap dipertahankan.</p>
                        </div>
                    </div>
                </div>
            </section>
            <section class="app-card-body grid gap-3 lg:grid-cols-[240px_minmax(0,1fr)] lg:gap-10">
                <h2 class="text-sm font-semibold">Biaya pengiriman</h2>
                <p class="max-w-prose text-sm leading-relaxed text-muted-foreground">Biaya pengiriman yang dicatat saat Stock Receiving dialokasikan ke nilai stok dan ikut dalam HPP. Komponen biaya barang dan pengiriman tetap dapat dilihat terpisah di laporan.</p>
            </section>
            <footer class="app-card-body flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <p class="text-sm text-muted-foreground" aria-live="polite">
                    <template v-if="hasChanges">Metode akan berubah dari <span class="font-medium text-foreground">{{ currentMethod.abbreviation }}</span> ke <span class="font-medium text-foreground">{{ selectedMethod.abbreviation }}</span>.</template>
                    <template v-else>Tidak ada perubahan yang belum disimpan.</template>
                </p>
                <div class="flex shrink-0 justify-end gap-2">
                    <Button v-if="hasChanges" type="button" variant="outline" :disabled="form.processing" @click="form.reset()">Batal</Button>
                    <Button type="submit" :disabled="form.processing || !hasChanges">{{ form.processing ? 'Menyimpan…' : 'Simpan Perubahan' }}</Button>
                </div>
            </footer>
        </form>
        <section class="app-card">
            <div class="app-card-header">
                <h2 class="font-semibold">Riwayat perubahan metode</h2>
                <p class="mt-1 text-sm text-muted-foreground">Waktu mulai berlakunya setiap metode perhitungan.</p>
            </div>
            <div v-if="history.length" class="divide-y">
                <div v-for="policy in history" :key="policy.id" class="flex flex-col justify-between gap-1 px-6 py-4 text-sm sm:flex-row sm:gap-4">
                    <span class="font-medium">{{ policy.method_label }}</span>
                    <span class="text-muted-foreground">{{ policy.effective_at_label }}</span>
                </div>
            </div>
            <div v-else class="app-card-body text-sm text-muted-foreground">Belum ada perubahan metode. Bisnis Anda menggunakan {{ currentMethod.label }} ({{ currentMethod.abbreviation }}).</div>
        </section>
    </div>
</template>
