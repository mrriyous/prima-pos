<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ScanBarcode, ShoppingBag, UserRound } from '@lucide/vue';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
import { dashboard, login } from '@/routes';
</script>

<template>
    <Head title="" />
    <main
        class="relative flex min-h-dvh items-center justify-center overflow-hidden bg-slate-50 px-6 py-12"
    >
        <div class="bg-primary absolute inset-x-0 top-0 h-1" />
        <section class="w-full max-w-xl text-center">
            <AppLogoIcon
                variant="full"
                class="mx-auto h-14 w-auto max-w-[280px]"
            />
            <h1
                class="mt-8 text-4xl font-semibold tracking-[-0.04em] text-slate-950 sm:text-5xl"
            >
                Kasir sederhana untuk toko Anda.
            </h1>
            <p
                class="mx-auto mt-5 max-w-md text-base leading-7 text-slate-600 dark:text-slate-300"
            >
                Kelola transaksi, produk, stok, dan pelanggan dari satu aplikasi
                yang mudah digunakan.
            </p>
            <div
                class="relative mx-auto mt-10 flex h-52 max-w-sm items-end justify-center"
            >
                <div
                    class="absolute bottom-0 h-28 w-64 rounded-[2rem] bg-emerald-100 dark:bg-emerald-950/60"
                />
                <div class="relative mb-5 flex items-end gap-5">
                    <div
                        class="flex h-28 w-24 flex-col items-center justify-center rounded-2xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900"
                    >
                        <UserRound class="text-primary size-10" /><span
                            class="mt-2 text-xs font-semibold text-slate-700 dark:text-slate-200"
                            >Kasir</span
                        >
                    </div>
                    <div
                        class="flex h-20 w-32 items-center justify-center rounded-xl bg-[#0b1f1a] text-white shadow-lg"
                    >
                        <ScanBarcode class="size-9" />
                    </div>
                    <ShoppingBag class="text-primary mb-2 size-12" />
                </div>
            </div>
            <Link
                v-if="$page.props.auth.user"
                :href="dashboard()"
                class="bg-primary hover:bg-primary/90 focus-visible:ring-primary mt-8 inline-flex h-12 items-center justify-center rounded-xl px-8 text-sm font-semibold text-white shadow-sm focus-visible:ring-2 focus-visible:ring-offset-2"
                >Buka dashboard</Link
            >
            <div
                v-else
                class="mt-8 flex flex-wrap items-center justify-center gap-3"
            >
                <Link
                    href="/register"
                    class="bg-primary hover:bg-primary/90 focus-visible:ring-primary inline-flex h-12 items-center justify-center rounded-xl px-8 text-sm font-semibold text-white shadow-sm focus-visible:ring-2 focus-visible:ring-offset-2"
                    >Coba gratis 14 hari</Link
                >
                <Link
                    :href="login()"
                    class="border-input hover:bg-muted focus-visible:ring-primary inline-flex h-12 items-center justify-center rounded-xl border bg-white px-8 text-sm font-semibold text-slate-900 focus-visible:ring-2 focus-visible:ring-offset-2"
                    >Masuk</Link
                >
            </div>
        </section>
    </main>
</template>
