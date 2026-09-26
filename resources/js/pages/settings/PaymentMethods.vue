<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Lock, Pencil, Plus, Trash } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type PaymentFieldDraft = {
    key?: string;
    label: string;
    required: boolean;
};

type PaymentMethodRow = {
    id: number;
    code: string;
    name: string;
    is_system: boolean;
    is_immutable: boolean;
    affects_cash_drawer: boolean;
    is_active: boolean;
    sort_order: number;
    fields: Array<{ key: string; label: string; required: boolean }>;
    field_count: number;
};

const props = defineProps<{
    methods: PaymentMethodRow[];
}>();

const dialogOpen = ref(false);
const editing = ref<PaymentMethodRow | null>(null);

const form = useForm({
    name: '',
    code: '',
    is_active: true as boolean,
    sort_order: 0,
    fields: [] as PaymentFieldDraft[],
});

const dialogTitle = computed(() =>
    editing.value ? 'Ubah metode pembayaran' : 'Tambah metode pembayaran',
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Metode pembayaran', href: '/settings/payment-methods' },
        ],
    },
});

function fieldSummary(method: PaymentMethodRow): string {
    if (method.affects_cash_drawer) {
        return 'Uang diterima + kembalian';
    }
    if (!method.fields.length) {
        return 'Tanpa field tambahan';
    }
    return method.fields
        .map(
            (field) =>
                `${field.label} (${field.required ? 'wajib' : 'opsional'})`,
        )
        .join(', ');
}

function openCreate(): void {
    editing.value = null;
    form.reset();
    form.name = '';
    form.code = '';
    form.is_active = true;
    form.sort_order = (props.methods.at(-1)?.sort_order ?? 0) + 1;
    form.fields = [{ label: 'Referensi', required: true }];
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(method: PaymentMethodRow): void {
    if (method.is_immutable) {
        return;
    }
    editing.value = method;
    form.name = method.name;
    form.code = method.code;
    form.is_active = method.is_active;
    form.sort_order = method.sort_order;
    form.fields = method.fields.map((field) => ({
        key: field.key,
        label: field.label,
        required: field.required,
    }));
    form.clearErrors();
    dialogOpen.value = true;
}

function fieldError(index: number): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `fields.${index}.label`
    ];
}

function addField(): void {
    form.fields.push({ label: '', required: false });
}

function removeField(index: number): void {
    form.fields.splice(index, 1);
}

function submit(): void {
    const payload = {
        name: form.name,
        is_active: form.is_active,
        sort_order: form.sort_order,
        fields: form.fields.map((field) => ({
            key: field.key,
            label: field.label,
            required: field.required,
        })),
    };

    if (editing.value) {
        form.transform(() => payload).put(
            `/settings/payment-methods/${editing.value.id}`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    dialogOpen.value = false;
                },
            },
        );
        return;
    }

    form.transform(() => ({
        ...payload,
        code: form.code || undefined,
    })).post('/settings/payment-methods', {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
            form.reset();
        },
    });
}

async function archiveMethod(method: PaymentMethodRow): Promise<void> {
    if (method.is_immutable) {
        return;
    }
    const confirmed = await confirmDialog({
        title: 'Arsipkan metode pembayaran?',
        description: `${method.name} tidak akan muncul di kasir. Riwayat penjualan tetap tersimpan.`,
        confirmLabel: 'Arsipkan',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) {
        return;
    }
    router.delete(`/settings/payment-methods/${method.id}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Metode pembayaran" />

    <h1 class="sr-only">Metode pembayaran</h1>

    <div class="space-y-6">
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <Heading
                variant="small"
                title="Metode pembayaran"
                description="Atur metode yang muncul di kasir dan field yang wajib atau opsional diisi."
            />
            <Button type="button" @click="openCreate">
                <Plus class="size-4" />
                Tambah metode
            </Button>
        </div>

        <div class="app-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="bg-muted/40 text-muted-foreground text-left">
                        <tr>
                            <th class="px-5 py-3 font-medium">Nama</th>
                            <th class="px-5 py-3 font-medium">Field kasir</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="method in methods"
                            :key="method.id"
                            class="align-top"
                        >
                            <td class="px-5 py-4">
                                <p class="font-medium">{{ method.name }}</p>
                                <p class="text-muted-foreground mt-1 text-xs">
                                    {{ method.code }}
                                    <template v-if="method.affects_cash_drawer">
                                        · kas drawer
                                    </template>
                                </p>
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                {{ fieldSummary(method) }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex rounded-md px-2 py-1 text-xs font-medium"
                                    :class="
                                        method.is_active
                                            ? 'text-primary bg-emerald-50'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{
                                        method.is_active ? 'Aktif' : 'Nonaktif'
                                    }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <template v-if="method.is_immutable">
                                        <span
                                            class="text-muted-foreground inline-flex items-center gap-1.5 text-xs"
                                        >
                                            <Lock class="size-3.5" />
                                            Terkunci
                                        </span>
                                    </template>
                                    <template v-else>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            @click="openEdit(method)"
                                        >
                                            <Pencil class="size-4" />
                                            Ubah
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                                            @click="archiveMethod(method)"
                                        >
                                            <Trash class="size-4" />
                                            Arsip
                                        </Button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <Dialog v-model:open="dialogOpen">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{ dialogTitle }}</DialogTitle>
                <DialogDescription>
                    Field yang ditambahkan akan diminta kasir saat memilih
                    metode ini.
                </DialogDescription>
            </DialogHeader>

            <form class="app-form-stack" @submit.prevent="submit">
                <div class="app-form-field">
                    <Label for="payment-method-name" required>Nama</Label>
                    <Input
                        id="payment-method-name"
                        v-model="form.name"
                        placeholder="contoh: Debit BCA"
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <div v-if="!editing" class="app-form-field">
                    <Label for="payment-method-code">Kode (opsional)</Label>
                    <Input
                        id="payment-method-code"
                        v-model="form.code"
                        placeholder="otomatis dari nama"
                    />
                    <p class="text-muted-foreground text-xs leading-5">
                        Kode dipakai di API dan laporan. Tidak bisa diubah
                        setelah dibuat.
                    </p>
                    <InputError :message="form.errors.code" />
                </div>

                <div class="app-form-field">
                    <Label>Status</Label>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            :class="
                                form.is_active
                                    ? 'border-primary text-primary bg-emerald-50'
                                    : ''
                            "
                            @click="form.is_active = true"
                        >
                            Aktif
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :class="
                                !form.is_active
                                    ? 'border-primary text-primary bg-emerald-50'
                                    : ''
                            "
                            @click="form.is_active = false"
                        >
                            Nonaktif
                        </Button>
                    </div>
                    <InputError :message="form.errors.is_active" />
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium">Field kasir</p>
                            <p class="text-muted-foreground text-xs">
                                Tandai tiap field wajib atau opsional.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="addField"
                        >
                            <Plus class="size-4" />
                            Tambah field
                        </Button>
                    </div>

                    <div
                        v-if="!form.fields.length"
                        class="text-muted-foreground rounded-lg border border-dashed px-4 py-6 text-center text-sm"
                    >
                        Tidak ada field tambahan. Kasir hanya memilih metode
                        ini.
                    </div>

                    <div
                        v-for="(field, index) in form.fields"
                        :key="field.key ?? index"
                        class="rounded-xl border p-4"
                    >
                        <div class="app-form-field">
                            <Label :for="`field-label-${index}`" required
                                >Label field</Label
                            >
                            <Input
                                :id="`field-label-${index}`"
                                v-model="field.label"
                                placeholder="contoh: No. referensi"
                            />
                            <InputError :message="fieldError(index)" />
                        </div>
                        <div
                            class="mt-3 flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :class="
                                        field.required
                                            ? 'border-primary text-primary bg-emerald-50'
                                            : ''
                                    "
                                    @click="field.required = true"
                                >
                                    Wajib
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :class="
                                        !field.required
                                            ? 'border-primary text-primary bg-emerald-50'
                                            : ''
                                    "
                                    @click="field.required = false"
                                >
                                    Opsional
                                </Button>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                                @click="removeField(index)"
                            >
                                <Trash class="size-4" />
                                Hapus
                            </Button>
                        </div>
                    </div>
                    <InputError :message="form.errors.fields" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="dialogOpen = false"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        Simpan
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
