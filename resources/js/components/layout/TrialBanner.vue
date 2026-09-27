<script setup lang="ts">
import { ArrowRight, CalendarDays } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    trialEndsAt: string | null;
    canUpgrade: boolean;
}>();

const remainingDays = computed<number | null>(() => {
    if (!props.trialEndsAt) return null;

    const endTime = new Date(props.trialEndsAt).getTime();
    if (Number.isNaN(endTime)) return null;

    return Math.max(1, Math.ceil((endTime - Date.now()) / 86_400_000));
});

const title = computed(() =>
    remainingDays.value === null
        ? 'Masa Trial Aktif'
        : `Trial tersisa ${remainingDays.value} hari`,
);
</script>

<template>
    <section
        class="relative mx-4 mt-4 overflow-hidden rounded-xl border border-emerald-200 bg-emerald-50/80 px-4 py-4 shadow-[0_1px_2px_rgba(6,78,59,0.04)] sm:mx-6 sm:px-5 lg:mx-8"
        role="status"
        aria-label="Status masa trial"
    >
        <CalendarDays
            aria-hidden="true"
            class="pointer-events-none absolute -right-5 -bottom-8 size-32 rotate-6 text-emerald-600/[0.07] sm:size-36"
            :stroke-width="1.5"
        />

        <div
            class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex min-w-0 items-start gap-3.5 sm:items-center">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white text-emerald-700 shadow-sm ring-1 ring-emerald-100"
                    aria-hidden="true"
                >
                    <CalendarDays class="size-5" :stroke-width="2" />
                </div>

                <div class="min-w-0">
                    <p
                        class="text-base font-semibold tracking-[-0.015em] text-emerald-950"
                    >
                        {{ title }}
                    </p>
                    <p
                        class="mt-0.5 max-w-3xl text-sm leading-5 text-emerald-950/70"
                    >
                        Nikmati semua fitur PrimaPOS. Upgrade sebelum masa trial
                        berakhir agar operasional tetap berjalan.
                    </p>
                </div>
            </div>

            <Button
                v-if="canUpgrade"
                size="field"
                as-child
                class="w-full shrink-0 shadow-sm sm:w-auto"
            >
                <Link href="/settings/subscription">
                    Upgrade Sekarang
                    <ArrowRight aria-hidden="true" />
                </Link>
            </Button>
        </div>
    </section>
</template>
