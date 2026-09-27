<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
import { home } from '@/routes';
</script>

<template>
    <div
        class="relative h-dvh flex-col items-center justify-center lg:grid lg:max-w-none lg:grid-cols-2 lg:px-0"
    >
        <div
            class="relative hidden h-full flex-col overflow-hidden bg-[#0b1f1a] p-10 text-white lg:flex"
        >
            <div
                class="absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(255_255_255/0.05)_1px,transparent_0)] bg-size-[48px_48px]"
            />
            <div class="pointer-events-none absolute inset-0 overflow-hidden">
                <div
                    class="absolute top-16 -left-16 h-96 w-96 rounded-full bg-emerald-400/20 blur-3xl"
                />
                <div
                    class="absolute right-0 bottom-10 h-80 w-80 rounded-full bg-emerald-700/30 blur-3xl"
                />
            </div>

            <div class="relative z-10 flex h-full flex-col">
                <Link
                    :href="home()"
                    class="flex items-center gap-3 text-lg font-semibold text-white"
                >
                    <AppLogoIcon class="size-10" />
                    PrimaPOS
                </Link>

                <div class="mt-16 flex flex-1 flex-col justify-center">
                    <h1
                        class="mb-6 text-4xl leading-tight font-extrabold tracking-tight sm:text-5xl"
                    >
                        <span class="block text-white">Kasir lebih cepat.</span>
                        <span
                            class="mt-2 block bg-linear-to-r from-emerald-200 to-emerald-400 bg-clip-text font-semibold text-transparent"
                            >Stok lebih akurat.</span
                        >
                    </h1>
                    <p class="mb-10 max-w-xl text-lg leading-relaxed text-white/90">
                        Mulai dalam beberapa menit. Satu tempat untuk transaksi,
                        stok, dan Shift.
                    </p>
                    <div class="flex flex-wrap items-center gap-6 text-sm">
                        <div class="flex items-center gap-2.5">
                            <div
                                class="size-1.5 shrink-0 rounded-full bg-emerald-300"
                            />
                            <span class="font-medium text-white"
                                >Coba gratis 14 hari</span
                            >
                        </div>
                        <div class="flex items-center gap-2.5">
                            <div
                                class="size-1.5 shrink-0 rounded-full bg-emerald-300"
                            />
                            <span class="font-medium text-white"
                                >Satu mesin POS aktif</span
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
                <Link
                    :href="home()"
                    class="flex justify-center pt-8 lg:hidden"
                >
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
