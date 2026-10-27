<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { BarChart3, Boxes, ScanBarcode } from '@lucide/vue';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
import { home } from '@/routes';
</script>

<template>
    <div
        class="relative h-dvh flex-col items-center justify-center lg:grid lg:max-w-none lg:grid-cols-2 lg:px-0"
    >
        <div
            class="relative hidden h-full flex-col overflow-hidden border-r border-white/10 bg-[#102018] p-10 text-white lg:flex xl:p-14"
        >
            <div class="bg-primary absolute inset-y-0 left-0 w-1.5" />
            <div
                class="app-barcode-pattern pointer-events-none absolute right-0 bottom-0 h-40 w-72 opacity-35"
                aria-hidden="true"
            />
            <div
                class="border-primary/15 pointer-events-none absolute right-20 bottom-0 h-56 w-56 translate-y-1/2 rounded-full border"
                aria-hidden="true"
            />

            <div class="relative z-10 flex h-full flex-col">
                <Link
                    :href="home()"
                    class="focus-visible:ring-sidebar-ring flex w-fit items-center rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-offset-4 focus-visible:ring-offset-[#102018]"
                >
                    <AppLogoIcon
                        variant="full"
                        on-dark
                        class="h-11 w-auto max-w-[240px]"
                    />
                </Link>

                <div class="flex flex-1 flex-col justify-center py-14">
                    <h1
                        class="max-w-xl text-4xl leading-[1.08] font-semibold tracking-[-0.045em] text-balance text-white xl:text-5xl"
                    >
                        Operasional toko, tetap dalam satu alur.
                    </h1>
                    <p class="mt-5 max-w-lg text-base leading-7 text-white/65">
                        Dari transaksi di kasir hingga laporan harian, PrimaPOS
                        membantu tim bekerja dengan data yang sama.
                    </p>

                    <div
                        class="mt-10 grid max-w-xl grid-cols-3 divide-x divide-white/10 overflow-hidden rounded-xl border border-white/10 bg-white/[0.04]"
                    >
                        <div class="flex flex-col gap-4 p-4 xl:p-5">
                            <ScanBarcode
                                class="size-5 text-[#b9ff66]"
                                aria-hidden="true"
                            />
                            <span class="text-sm font-medium text-white/85"
                                >Catat penjualan</span
                            >
                        </div>
                        <div class="flex flex-col gap-4 p-4 xl:p-5">
                            <Boxes
                                class="size-5 text-[#b9ff66]"
                                aria-hidden="true"
                            />
                            <span class="text-sm font-medium text-white/85"
                                >Pantau stok</span
                            >
                        </div>
                        <div class="flex flex-col gap-4 p-4 xl:p-5">
                            <BarChart3
                                class="size-5 text-[#b9ff66]"
                                aria-hidden="true"
                            />
                            <span class="text-sm font-medium text-white/85"
                                >Baca laporan</span
                            >
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div
            class="relative flex max-h-full min-h-full flex-col overflow-x-hidden overflow-y-auto bg-white"
        >
            <div
                class="relative mx-auto my-auto flex min-h-full w-full max-w-4xl flex-col px-4 lg:px-8"
            >
                <Link :href="home()" class="flex justify-center pt-8 lg:hidden">
                    <AppLogoIcon
                        variant="full"
                        class="h-12 w-auto max-w-[220px]"
                    />
                </Link>
                <slot />
            </div>
        </div>
    </div>
</template>
