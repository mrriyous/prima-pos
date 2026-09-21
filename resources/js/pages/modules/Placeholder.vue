<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Construction } from '@lucide/vue';

const props = defineProps<{
    title: string;
    description: string;
    nextStep: string;
}>();
</script>

<template>
    <Head :title="props.title" />
    <main class="flex min-h-[calc(100vh-4rem)] items-center justify-center p-6">
        <section
            class="bg-card w-full max-w-2xl rounded-2xl border p-8 shadow-xs sm:p-10"
        >
            <div
                class="text-primary flex size-12 items-center justify-center rounded-xl bg-emerald-50 dark:bg-emerald-950/40"
            >
                <Construction class="size-5" />
            </div>
            <h1 class="mt-6 text-3xl font-semibold tracking-[-0.035em]">
                {{ props.title }}
            </h1>
            <p class="text-muted-foreground mt-3 max-w-xl text-base leading-7">
                {{ props.description }}
            </p>
            <div
                class="mt-8 rounded-xl border border-emerald-100 bg-emerald-50/60 p-4 dark:border-emerald-900 dark:bg-emerald-950/25"
            >
                <p class="text-primary text-sm font-semibold">
                    Langkah berikutnya
                </p>
                <p
                    class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300"
                >
                    {{ props.nextStep }}
                </p>
            </div>
            <Link
                href="/dashboard"
                class="text-primary mt-8 inline-flex items-center gap-2 text-sm font-semibold hover:underline"
                ><ArrowLeft class="size-4" /> Kembali ke dashboard</Link
            >
        </section>
    </main>
</template>
