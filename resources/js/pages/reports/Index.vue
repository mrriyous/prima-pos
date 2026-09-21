<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { BarChart3, CalendarRange } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    DateRangePicker,
    type DateRangeValue,
} from '@/components/ui/date-picker';

const today = new Date();
const start = new Date(today.getFullYear(), today.getMonth(), 1);
const ymd = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const period = ref<DateRangeValue>({ from: ymd(start), to: ymd(today) });
const formatter = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const periodLabel = computed(
    () =>
        `${formatter.format(new Date(`${period.value.from}T12:00:00`))} – ${formatter.format(new Date(`${period.value.to}T12:00:00`))}`,
);
</script>

<template>
    <Head title="Laporan" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <p class="text-primary text-sm font-semibold">Analitik toko</p>
                <h1 class="app-page-title mt-1">Laporan</h1>
                <p class="text-muted-foreground mt-2">
                    Pantau penjualan, stok, keuntungan, dan metode pembayaran.
                </p>
            </div>
            <div class="w-full sm:w-80">
                <label class="mb-2 block text-sm font-medium"
                    >Periode laporan</label
                >
                <DateRangePicker v-model="period" />
            </div>
        </header>

        <section class="app-card overflow-hidden">
            <div class="app-card-header flex items-center gap-3">
                <div
                    class="bg-accent text-primary flex size-10 items-center justify-center rounded-lg"
                >
                    <CalendarRange class="size-5" />
                </div>
                <div>
                    <h2 class="font-semibold">{{ periodLabel }}</h2>
                    <p class="text-muted-foreground text-sm">
                        Periode aktif untuk seluruh ringkasan laporan.
                    </p>
                </div>
            </div>
            <div
                class="app-card-body flex min-h-64 flex-col items-center justify-center text-center"
            >
                <div
                    class="bg-accent text-primary flex size-14 items-center justify-center rounded-xl"
                >
                    <BarChart3 class="size-6" />
                </div>
                <h3 class="mt-5 text-lg font-semibold">
                    Ringkasan laporan sedang disiapkan
                </h3>
                <p
                    class="text-muted-foreground mt-2 max-w-lg text-sm leading-6"
                >
                    Filter tanggal sudah siap digunakan. Metrik laporan akan
                    mengikuti data transaksi dan persediaan yang telah
                    tervalidasi.
                </p>
            </div>
        </section>
    </main>
</template>
