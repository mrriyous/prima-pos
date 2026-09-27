<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/layout/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
    wide?: boolean;
}>();
</script>

<template>
    <div
        class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10"
    >
        <div class="w-full" :class="wide ? 'max-w-lg' : 'max-w-sm'">
            <div class="flex flex-col gap-4">
                <div class="flex flex-col items-center gap-0">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-4 font-medium"
                    >
                        <AppLogoIcon
                            variant="full"
                            class="mb-1 w-auto max-w-55"
                        />

                        <span class="sr-only">PrimaPOS</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <!-- <h1 class="text-xl font-medium">{{ title }}</h1> -->
                        <p class="text-muted-foreground text-center text-sm">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
