<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { RotateCcw, Save } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import Heading from '@/components/layout/Heading.vue';
import ReceiptPreview from '@/components/settings/ReceiptPreview.vue';
import ReceiptSectionEditor from '@/components/settings/ReceiptSectionEditor.vue';
import { Button } from '@/components/ui/button';
import { confirmDialog } from '@/composables/useConfirmDialog';
import type { PaperWidth } from '@/lib/printer/paper';
import { DEFAULT_PAPER_WIDTH } from '@/lib/printer/paper';
import {
    resolveReceiptLayout,
    type ReceiptVariable,
} from '@/lib/printer/receiptTemplate';
import type { ReceiptLayout } from '@/lib/printer/types';

type Section = keyof ReceiptLayout;

const props = defineProps<{
    template: ReceiptLayout;
    defaultTemplate: ReceiptLayout;
    variables: ReceiptVariable[];
    previewLocation: string | null;
    limits: { lines: number; lineLength: number };
}>();

const paperWidth = ref<PaperWidth>(DEFAULT_PAPER_WIDTH);
const activeLine = ref<{ section: Section; index: number; caret: number }>({
    section: 'header',
    index: -1,
    caret: 0,
});

const form = useForm<ReceiptLayout>({
    header: props.template.header.map((line) => ({ ...line })),
    footer: props.template.footer.map((line) => ({ ...line })),
});

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const previewLayout = computed(() =>
    resolveReceiptLayout(
        { header: form.header, footer: form.footer },
        props.variables,
    ),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pengaturan', href: '/settings' },
            { title: 'Struk', href: '/settings/receipt' },
        ],
    },
});

function focusLine(
    section: Section,
    target: { index: number; caret: number },
): void {
    activeLine.value = { section, ...target };
}

async function insertVariable(token: string): Promise<void> {
    const { section, index, caret } = activeLine.value;
    const lines = form[section];
    let lineIndex = index;
    let position = caret;

    if (lineIndex < 0 || lineIndex >= lines.length) {
        if (lines.length >= props.limits.lines) return;
        form[section] = [...lines, { text: '', center: true }];
        lineIndex = lines.length;
        position = 0;
    }

    const current = form[section][lineIndex].text;
    const at = Math.min(position, current.length);
    const text = current.slice(0, at) + token + current.slice(at);
    if (text.length > props.limits.lineLength) return;

    form[section] = form[section].map((line, lineNumber) =>
        lineNumber === lineIndex ? { ...line, text } : line,
    );
    activeLine.value = { section, index: lineIndex, caret: at + token.length };

    await nextTick();
    const input = document.getElementById(
        `receipt-${section}-${lineIndex}`,
    ) as HTMLInputElement | null;
    input?.focus();
    input?.setSelectionRange(at + token.length, at + token.length);
}

async function restoreDefault(): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Pakai format bawaan?',
        description:
            'Header dan footer diganti dengan format bawaan. Perubahan baru tersimpan setelah Anda menekan Simpan.',
        confirmLabel: 'Pakai format bawaan',
        variant: 'default',
    });
    if (!confirmed) return;

    form.header = props.defaultTemplate.header.map((line) => ({ ...line }));
    form.footer = props.defaultTemplate.footer.map((line) => ({ ...line }));
    activeLine.value = { section: 'header', index: -1, caret: 0 };
}

function submit(): void {
    form.patch('/settings/receipt', {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Struk" />

    <h1 class="sr-only">Struk</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Struk"
            description="Susun header dan footer struk. Variabel diisi otomatis sesuai lokasi yang mencetak."
        />

        <div
            class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(240px,300px)] lg:items-start"
        >
            <form class="app-card divide-y" @submit.prevent="submit">
                <section class="app-card-body flex flex-col gap-5">
                    <div>
                        <h2 class="font-semibold">Variabel</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Klik untuk menyisipkan ke baris yang sedang dipilih.
                            Baris dengan variabel kosong tidak dicetak.
                        </p>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <Button
                            v-for="variable in variables"
                            :key="variable.key"
                            type="button"
                            variant="outline"
                            class="h-auto min-h-11 flex-col items-start justify-center gap-0.5 px-3 py-2 text-left"
                            @mousedown.prevent
                            @click="insertVariable(variable.token)"
                        >
                            <span class="text-primary font-mono text-xs">
                                {{ variable.token }}
                            </span>
                            <span class="text-foreground text-sm font-medium">
                                {{ variable.label }}
                            </span>
                            <span
                                class="text-muted-foreground w-full truncate text-xs font-normal"
                            >
                                {{ variable.value || 'Belum diisi' }}
                            </span>
                        </Button>
                    </div>
                </section>

                <ReceiptSectionEditor
                    v-model:lines="form.header"
                    section="header"
                    title="Header"
                    description="Tercetak di bagian atas, sebelum nomor invoice."
                    :errors="errors"
                    :max-lines="limits.lines"
                    :max-length="limits.lineLength"
                    @focus-line="focusLine('header', $event)"
                />

                <ReceiptSectionEditor
                    v-model:lines="form.footer"
                    section="footer"
                    title="Footer"
                    description="Tercetak di bawah pembayaran."
                    :errors="errors"
                    :max-lines="limits.lines"
                    :max-length="limits.lineLength"
                    @focus-line="focusLine('footer', $event)"
                />

                <div
                    class="app-card-body flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end"
                >
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="restoreDefault"
                    >
                        <RotateCcw class="size-4" />
                        Pakai format bawaan
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Save class="size-4" />
                        Simpan
                    </Button>
                </div>
            </form>

            <aside class="space-y-3 lg:sticky lg:top-6">
                <div>
                    <h2 class="text-sm font-semibold">Pratinjau</h2>
                    <p
                        v-if="previewLocation"
                        class="text-muted-foreground mt-1 text-xs"
                    >
                        Contoh data lokasi:
                        <span class="text-foreground font-medium">{{
                            previewLocation
                        }}</span>
                    </p>
                </div>
                <ReceiptPreview
                    :layout="previewLayout"
                    :paper-width="paperWidth"
                    @update:paper-width="paperWidth = $event"
                />
            </aside>
        </div>
    </div>
</template>
