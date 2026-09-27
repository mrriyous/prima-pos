<script setup lang="ts">
import {
    AlignCenter,
    AlignLeft,
    ChevronDown,
    ChevronUp,
    Plus,
    Trash2,
} from '@lucide/vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { ReceiptLine } from '@/lib/printer/types';
import { cn } from '@/lib/utils';

const props = defineProps<{
    section: 'header' | 'footer';
    title: string;
    description: string;
    lines: ReceiptLine[];
    errors: Record<string, string | undefined>;
    maxLines: number;
    maxLength: number;
}>();

const emit = defineEmits<{
    'update:lines': [lines: ReceiptLine[]];
    'focus-line': [target: { index: number; caret: number }];
}>();

function update(lines: ReceiptLine[]): void {
    emit('update:lines', lines);
}

function setText(index: number, text: string | number): void {
    update(
        props.lines.map((line, position) =>
            position === index ? { ...line, text: String(text) } : line,
        ),
    );
}

function toggleCenter(index: number): void {
    update(
        props.lines.map((line, position) =>
            position === index ? { ...line, center: !line.center } : line,
        ),
    );
}

function move(index: number, offset: -1 | 1): void {
    const target = index + offset;
    if (target < 0 || target >= props.lines.length) return;
    const lines = [...props.lines];
    [lines[index], lines[target]] = [lines[target], lines[index]];
    update(lines);
}

function remove(index: number): void {
    update(props.lines.filter((_, position) => position !== index));
}

function add(): void {
    if (props.lines.length >= props.maxLines) return;
    update([...props.lines, { text: '', center: true }]);
    emit('focus-line', { index: props.lines.length, caret: 0 });
}

function trackCaret(index: number, event: Event): void {
    const input = event.target as HTMLInputElement;
    emit('focus-line', {
        index,
        caret: input.selectionStart ?? input.value.length,
    });
}
</script>

<template>
    <section class="app-card">
        <div class="app-card-header flex items-start justify-between gap-4">
            <div>
                <h2 class="font-semibold">{{ title }}</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    {{ description }}
                </p>
            </div>
            <span class="text-muted-foreground shrink-0 text-xs tabular-nums">
                {{ lines.length }}/{{ maxLines }}
            </span>
        </div>
        <div class="app-card-body space-y-3">
            <p
                v-if="!lines.length"
                class="text-muted-foreground rounded-lg border border-dashed px-4 py-6 text-center text-sm"
            >
                Belum ada baris. Bagian ini tidak dicetak.
            </p>

            <div
                v-for="(line, index) in lines"
                :key="index"
                class="app-form-field"
            >
                <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                    <Input
                        :id="`receipt-${section}-${index}`"
                        :model-value="line.text"
                        :maxlength="maxLength"
                        :aria-label="`${title} baris ${index + 1}`"
                        :aria-invalid="
                            Boolean(errors[`${section}.${index}.text`])
                        "
                        :class="
                            cn(
                                'min-w-0 basis-full font-mono sm:flex-1 sm:basis-auto',
                                line.center && 'text-center',
                            )
                        "
                        placeholder="Baris kosong = jarak"
                        @update:model-value="setText(index, $event)"
                        @focus="trackCaret(index, $event)"
                        @click="trackCaret(index, $event)"
                        @keyup="trackCaret(index, $event)"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="field"
                        :class="
                            cn(
                                'w-11 px-0',
                                line.center &&
                                    'border-primary bg-accent text-primary',
                            )
                        "
                        :aria-pressed="line.center"
                        :aria-label="
                            line.center
                                ? 'Rata tengah aktif'
                                : 'Rata kiri aktif'
                        "
                        :title="line.center ? 'Rata tengah' : 'Rata kiri'"
                        @click="toggleCenter(index)"
                    >
                        <AlignCenter v-if="line.center" class="size-4" />
                        <AlignLeft v-else class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="field"
                        class="w-11 px-0"
                        aria-label="Pindah ke atas"
                        :disabled="index === 0"
                        @click="move(index, -1)"
                    >
                        <ChevronUp class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="field"
                        class="w-11 px-0"
                        aria-label="Pindah ke bawah"
                        :disabled="index === lines.length - 1"
                        @click="move(index, 1)"
                    >
                        <ChevronDown class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="field"
                        class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive w-11 px-0"
                        aria-label="Hapus baris"
                        @click="remove(index)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
                <InputError :message="errors[`${section}.${index}.text`]" />
            </div>

            <InputError :message="errors[section]" />

            <Button
                type="button"
                variant="outline"
                :disabled="lines.length >= maxLines"
                @click="add"
            >
                <Plus class="size-4" />
                Tambah baris
            </Button>
        </div>
    </section>
</template>
