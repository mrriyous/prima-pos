<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    password: string;
    confirmation: string;
}>();

const hasLowercase = computed(() => /[a-z]/.test(props.password));
const hasUppercase = computed(() => /[A-Z]/.test(props.password));
const hasNumber = computed(() => /[0-9]/.test(props.password));
const hasSymbol = computed(() => /[^a-zA-Z0-9]/.test(props.password));
const meetsRequirements = computed(
    () =>
        props.password.length >= 12 &&
        hasLowercase.value &&
        hasUppercase.value &&
        hasNumber.value &&
        hasSymbol.value,
);
const passwordsMatch = computed(
    () => props.password.length > 0 && props.password === props.confirmation,
);

const strength = computed(() => {
    if (!props.password) {
        return 0;
    }

    let score = 0;
    if (props.password.length >= 8) score++;
    if (props.password.length >= 12) score++;
    if (hasLowercase.value && hasUppercase.value) score++;
    if (hasNumber.value && hasSymbol.value) score++;

    return Math.min(score, 4);
});

const level = computed(() => {
    if (strength.value <= 2) {
        return { color: 'red', text: 'Lemah' };
    }
    if (strength.value === 3) {
        return { color: 'orange', text: 'Sedang' };
    }

    return { color: 'green', text: 'Kuat' };
});
</script>

<template>
    <div class="grid gap-3">
        <div class="relative">
            <div class="flex gap-1">
                <div
                    v-for="index in 4"
                    :key="index"
                    :class="
                        cn(
                            'h-1 flex-1 rounded-full transition-colors duration-500',
                            password && index <= strength
                                ? level.color === 'red'
                                    ? 'bg-red-500'
                                    : level.color === 'orange'
                                      ? 'bg-orange-500'
                                      : 'bg-emerald-500'
                                : 'bg-neutral-200',
                        )
                    "
                />
            </div>
            <span
                v-if="password"
                class="absolute top-full right-0 mt-1 text-sm font-medium"
                :class="{
                    'text-red-500': level.color === 'red',
                    'text-orange-500': level.color === 'orange',
                    'text-emerald-600': level.color === 'green',
                }"
            >
                {{ level.text }}
            </span>
        </div>

        <div class="grid gap-2 pt-5">
            <div class="flex items-center gap-3">
                <Check
                    v-if="meetsRequirements"
                    class="size-4 shrink-0 text-emerald-600"
                />
                <div
                    v-else
                    class="size-4 shrink-0 rounded border border-neutral-300"
                />
                <span
                    class="text-xs"
                    :class="
                        meetsRequirements
                            ? 'text-foreground'
                            : 'text-muted-foreground'
                    "
                >
                    Minimal 12 karakter, huruf besar, huruf kecil, angka, dan
                    simbol.
                </span>
            </div>
            <div class="flex items-center gap-3">
                <Check
                    v-if="passwordsMatch"
                    class="size-4 shrink-0 text-emerald-600"
                />
                <div
                    v-else
                    class="size-4 shrink-0 rounded border border-neutral-300"
                />
                <span
                    class="text-xs"
                    :class="
                        passwordsMatch
                            ? 'text-foreground'
                            : 'text-muted-foreground'
                    "
                >
                    Password dan konfirmasi sama.
                </span>
            </div>
        </div>
    </div>
</template>
