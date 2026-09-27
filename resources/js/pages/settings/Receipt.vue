<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/layout/Heading.vue';
import InputError from '@/components/form/InputError.vue';
import ReceiptPreview from '@/components/settings/ReceiptPreview.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { PaperWidth } from '@/lib/printer/paper';
import { DEFAULT_PAPER_WIDTH } from '@/lib/printer/paper';

type BusinessSettings = {
    name: string;
    address: string | null;
    phone: string | null;
    location_code: string;
    receipt_footer: string | null;
};

const props = defineProps<{
    business: BusinessSettings;
}>();

const paperWidth = ref<PaperWidth>(DEFAULT_PAPER_WIDTH);

const form = useForm({
    receipt_footer: props.business.receipt_footer ?? '',
});

const previewStore = computed(() => ({
    name: props.business.name,
    address: props.business.address,
    phone: props.business.phone,
    receiptFooter: form.receipt_footer,
}));

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pengaturan', href: '/settings' },
            { title: 'Struk', href: '/settings/receipt' },
        ],
    },
});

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
            description="Atur footer struk. Nama, alamat, dan telepon diambil dari pengaturan Bisnis."
        />

        <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(240px,280px)] lg:items-start">
            <form class="app-form-stack" @submit.prevent="submit">
                <div class="app-form-field">
                    <Label for="receipt-footer">Footer struk</Label>
                    <Textarea
                        id="receipt-footer"
                        v-model="form.receipt_footer"
                        rows="4"
                        placeholder="contoh: Terima kasih sudah belanja"
                    />
                    <p class="text-muted-foreground text-xs leading-5">
                        Tampil di bawah pembayaran. Kosongkan untuk memakai
                        pesan default.
                    </p>
                    <InputError :message="form.errors.receipt_footer" />
                </div>

                <div>
                    <Button type="submit" :disabled="form.processing">
                        <Save class="size-4" />
                        Simpan
                    </Button>
                </div>
            </form>

            <aside class="space-y-3 lg:sticky lg:top-6">
                <h2 class="text-sm font-semibold">Pratinjau</h2>
                <ReceiptPreview
                    :store="previewStore"
                    :paper-width="paperWidth"
                    @update:paper-width="paperWidth = $event"
                />
            </aside>
        </div>
    </div>
</template>
