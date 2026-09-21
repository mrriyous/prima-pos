<script setup lang="ts">
import { CircleAlert } from '@lucide/vue';

defineProps<{
    message: string;
}>();
</script>

<template>
    <Transition
        enter-active-class="transition duration-150 ease-out"
        enter-from-class="scale-95 opacity-0"
        leave-active-class="transition duration-100 ease-in"
        leave-to-class="scale-95 opacity-0"
    >
        <div
            v-if="message"
            role="alert"
            aria-live="assertive"
            class="pointer-events-none fixed inset-x-0 top-20 z-50 flex justify-center px-6"
        >
            <div
                class="border-destructive/30 bg-destructive flex max-w-md items-center gap-3 rounded-xl border px-5 py-4 text-white shadow-2xl shadow-red-950/25"
            >
                <CircleAlert class="size-6 shrink-0" />
                <p class="text-sm leading-6 font-semibold">{{ message }}</p>
            </div>
        </div>
    </Transition>
</template>
