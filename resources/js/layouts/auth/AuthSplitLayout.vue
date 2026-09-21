<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

const name = usePage().props.name;
defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <div class="relative grid min-h-dvh items-center lg:grid-cols-2">
        <section
            class="relative hidden h-full min-h-dvh flex-col overflow-hidden bg-[#0b1f1a] p-12 text-white lg:flex"
        >
            <div
                class="absolute inset-0 bg-[radial-gradient(circle_at_15%_15%,rgba(16,185,129,0.28),transparent_38%)]"
            />
            <Link
                :href="home()"
                class="relative z-20 flex items-center gap-2.5 text-lg font-semibold"
            >
                <AppLogoIcon class="size-10" />
                {{ name }}
            </Link>
            <div class="relative z-20 mt-auto max-w-lg pb-8">
                <div
                    class="mb-8 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1.5 text-sm text-white/80"
                >
                    <span class="size-2 rounded-full bg-emerald-400" /> Dibuat
                    untuk operasional toko
                </div>
                <h2
                    class="text-4xl leading-tight font-semibold tracking-[-0.035em]"
                >
                    Pantau penjualan, shift, dan stok.
                </h2>
                <p class="mt-5 max-w-md text-base leading-7 text-slate-300">
                    Satu aplikasi untuk kasir, stok, dan tutup shift.
                </p>
                <div class="mt-10 grid grid-cols-3 gap-3 text-sm">
                    <div class="border-l border-emerald-400/60 pl-3">
                        <strong class="block">Cepat</strong
                        ><span class="text-slate-400">bertransaksi</span>
                    </div>
                    <div class="border-l border-emerald-400/60 pl-3">
                        <strong class="block">Rapi</strong
                        ><span class="text-slate-400">mengelola stok</span>
                    </div>
                    <div class="border-l border-emerald-400/60 pl-3">
                        <strong class="block">Akurat</strong
                        ><span class="text-slate-400">rekonsiliasi</span>
                    </div>
                </div>
            </div>
        </section>
        <section class="px-6 py-10 sm:px-10 lg:p-12">
            <div
                class="mx-auto flex w-full max-w-[390px] flex-col justify-center space-y-7"
            >
                <div class="text-center lg:text-left">
                    <div class="mb-8 flex justify-center lg:hidden">
                        <AppLogoIcon
                            variant="full"
                            class="h-12 w-auto max-w-[220px]"
                        />
                    </div>
                    <h1
                        v-if="title"
                        class="text-2xl font-semibold tracking-[-0.025em]"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-muted-foreground mt-2 text-sm"
                    >
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </section>
    </div>
</template>
