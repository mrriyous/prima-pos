<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    document: {
        title: string;
        updated_label: string;
        updated_at: string;
        intro: string;
        related?: { href: string; label: string };
        sections: {
            id: string;
            title: string;
            paragraphs?: string[];
            list?: string[];
        }[];
    };
}>();
</script>

<template>
    <Head :title="document.title" />

    <div class="min-h-dvh bg-white">
        <header class="border-b">
            <div
                class="mx-auto flex h-16 max-w-3xl items-center justify-between px-4 sm:px-6"
            >
                <Link :href="home()" class="flex items-center">
                    <AppLogoIcon
                        variant="full"
                        class="h-9 w-auto max-w-[180px]"
                    />
                </Link>
                <Link
                    v-if="document.related"
                    :href="document.related.href"
                    class="text-primary text-sm font-medium"
                >
                    {{ document.related.label }}
                </Link>
            </div>
        </header>

        <section class="bg-[#0b1f1a] text-white">
            <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
                <h1 class="text-4xl font-extrabold tracking-tight">
                    {{ document.title }}
                </h1>
                <p class="mt-3 text-sm text-white/70">
                    {{ document.updated_label }} {{ document.updated_at }}
                </p>
            </div>
        </section>

        <article
            class="mx-auto max-w-3xl space-y-8 px-4 py-10 sm:px-6 sm:py-14"
        >
            <p class="text-base leading-7 text-neutral-700">
                {{ document.intro }}
            </p>
            <section
                v-for="section in document.sections"
                :id="section.id"
                :key="section.id"
                class="space-y-3"
            >
                <h2 class="text-xl font-semibold tracking-tight">
                    {{ section.title }}
                </h2>
                <p
                    v-for="(paragraph, index) in section.paragraphs"
                    :key="index"
                    class="text-sm leading-7 text-neutral-700"
                >
                    {{ paragraph }}
                </p>
                <ul
                    v-if="section.list?.length"
                    class="list-disc space-y-1 pl-5 text-sm leading-7 text-neutral-700"
                >
                    <li v-for="item in section.list" :key="item">{{ item }}</li>
                </ul>
            </section>
        </article>
    </div>
</template>
