<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Copy,
    KeyRound,
    Monitor,
    Pencil,
    Plus,
    Save,
    Search,
    Trash,
    Unplug,
} from '@lucide/vue';
import { computed, ComputedRef, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import CustomSelect from '@/components/CustomSelect.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { notifySuccess } from '@/lib/notify';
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
import { errorMessage, http } from '@/services/api';

type PosMachineRow = {
    id: number;
    name: string;
    code: string;
    location_id: number | null;
    location_name: string | null;
    has_open_shift: boolean;
    open_shift_operator: string | null;
    has_device_token: boolean;
    device_token_hint: string | null;
    device_token_rotated_at: string | null;
    device_token_expires_at: string | null;
    is_device_assigned: boolean;
    device_last_used_at: string | null;
    created_at: string | null;
};

type LinkItem = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    machines: {
        data: PosMachineRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string;
    };
    active_count: number;
    max_active_pos_machines: number;
    seat_limit_message: string;
    locations: Array<{ id: number; name: string; code: string }>;
}>();
const locationOptions = computed(() =>
    props.locations.map((location) => ({
        value: String(location.id),
        label: `${location.name} · ${location.code}`,
    })),
);

const filters = reactive({
    search: props.filters.search ?? '',
});
const createOpen = ref(false);
const editOpen = ref(false);
const tokenOpen = ref(false);
const generatedToken = ref<string | null>(null);
const generatingToken = ref(false);
const tokenCopied = ref(false);
const selectedMachine = ref<PosMachineRow | null>(null);
const createForm = useForm({
    name: '',
    code: '',
    location_id: props.locations[0]?.id ? String(props.locations[0].id) : '',
});
const editForm = useForm({
    name: '',
    code: '',
    location_id: '',
});
const atSeatLimit = computed(
    () => props.active_count >= props.max_active_pos_machines,
);

const tokenModalCopy: ComputedRef<{
    description: string;
    body?: string | null;
}> = computed(() => {
    const machine = selectedMachine.value;
    const name = machine?.name ?? 'mesin ini';

    if (machine?.has_device_token) {
        return {
            description: `Mengganti token akan mencabut akses perangkat lama dan menutup Shift yang sedang berjalan secara otomatis.`,
        };
    }

    return {
        description: `Buat token untuk menghubungkan Device ke <strong>${name}</strong>. Token hanya berlaku untuk satu perangkat.`,
    };
});

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Mesin POS', href: '/pos-machines' }],
    },
});

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}

function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}

function applyFilters(): void {
    router.get(
        '/pos-machines',
        {
            search: filters.search || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    filters.search = '';
    applyFilters();
}

function openCreate(): void {
    createForm.reset();
    createForm.clearErrors();
    createForm.location_id = props.locations[0]?.id
        ? String(props.locations[0].id)
        : '';
    createOpen.value = true;
}

function submitCreate(): void {
    createForm.post('/pos-machines', {
        preserveScroll: true,
        onSuccess: () => {
            createOpen.value = false;
            createForm.reset();
        },
    });
}

function openEdit(machine: PosMachineRow): void {
    selectedMachine.value = machine;
    editForm.name = machine.name;
    editForm.code = machine.code;
    editForm.location_id = machine.location_id
        ? String(machine.location_id)
        : '';
    editForm.clearErrors();
    editOpen.value = true;
}

function submitEdit(): void {
    if (!selectedMachine.value) return;
    editForm.put(`/pos-machines/${selectedMachine.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editOpen.value = false;
        },
    });
}

async function deleteMachine(machine: PosMachineRow): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Hapus mesin POS?',
        description: `${machine.name} akan dihapus dari daftar mesin POS. Riwayat shift tetap tersimpan.`,
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) {
        return;
    }

    router.delete(`/pos-machines/${machine.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            notifySuccess('Mesin POS berhasil dihapus.');
        },
        onError: (errors) =>
            toast.error(
                String(errors.machine ?? 'Mesin POS belum dapat dihapus.'),
            ),
    });
}

function openDeviceToken(machine: PosMachineRow): void {
    selectedMachine.value = machine;
    generatedToken.value = null;
    tokenCopied.value = false;
    tokenOpen.value = true;
}

async function generateDeviceToken(): Promise<void> {
    if (!selectedMachine.value || generatingToken.value) return;
    if (selectedMachine.value.has_device_token) {
        const confirmed = await confirmDialog({
            title: 'Ganti token perangkat?',
            description: selectedMachine.value.has_open_shift
                ? 'Akses perangkat lama akan dicabut dan Shift yang sedang berjalan akan ditutup otomatis.'
                : 'Akses perangkat lama akan langsung dicabut.',
            confirmLabel: 'Ganti token',
            cancelLabel: 'Batal',
        });
        if (!confirmed) return;
    }
    generatingToken.value = true;
    try {
        const response = await http.post<{ token: string }>(
            `/pos-machines/${selectedMachine.value.id}/device-token`,
        );
        generatedToken.value = response.data.token;
        router.reload({ only: ['machines'] });
    } catch (error) {
        toast.error(errorMessage(error, 'Token perangkat gagal dibuat.'));
    } finally {
        generatingToken.value = false;
    }
}

async function revokeDeviceToken(machine: PosMachineRow): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Cabut akses perangkat?',
        description: machine.has_open_shift
            ? 'Perangkat akan dikeluarkan dan Shift yang sedang berjalan akan ditutup otomatis menggunakan saldo sistem.'
            : 'Perangkat tidak dapat digunakan sampai token baru dibuat.',
        confirmLabel: 'Cabut akses',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;
    try {
        await http.delete(`/pos-machines/${machine.id}/device-token`);
        toast.success('Akses perangkat dicabut.');
        router.reload({ only: ['machines'] });
    } catch (error) {
        toast.error(
            errorMessage(error, 'Akses perangkat belum dapat dicabut.'),
        );
    }
}

async function copyDeviceToken(): Promise<void> {
    if (!generatedToken.value) return;
    await navigator.clipboard.writeText(generatedToken.value);
    tokenCopied.value = true;
    toast.success('Token perangkat disalin.');
}

function selectToken(event: FocusEvent): void {
    (event.target as HTMLInputElement | null)?.select();
}
</script>

<template>
    <Head title="Mesin POS" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Mesin POS</h1>
                <p class="text-muted-foreground mt-2 max-w-2xl">
                    Daftarkan terminal kasir yang boleh dipilih saat masuk. Satu
                    shift terbuka hanya boleh berjalan di satu mesin.
                </p>
            </div>
            <Button v-if="!atSeatLimit" @click="openCreate">
                <Plus class="size-4" />Tambah mesin
            </Button>
        </header>

        <div
            v-if="atSeatLimit"
            class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"
            role="status"
        >
            {{ seat_limit_message }}
        </div>

        <section class="app-card p-5">
            <form
                class="grid gap-4 md:grid-cols-[minmax(220px,1fr)_auto] md:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="machine-search">Cari</Label>
                    <div class="relative">
                        <Search
                            class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                        />
                        <Input
                            id="machine-search"
                            v-model="filters.search"
                            class="pl-10"
                            placeholder="Nama atau nomor mesin"
                        />
                    </div>
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button>
                    <Button
                        type="button"
                        size="field"
                        variant="outline"
                        @click="resetFilters"
                        >Reset</Button
                    >
                </div>
            </form>
        </section>

        <section class="app-card overflow-hidden">
            <div
                class="app-card-header flex items-center justify-between gap-4"
            >
                <div>
                    <h2 class="font-semibold">Daftar mesin</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ machines.total }} mesin · batas paket
                        {{ max_active_pos_machines }}
                    </p>
                </div>
                <Monitor class="text-primary size-5" />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-220 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Mesin</th>
                            <th class="px-5 py-3 text-left">Nomor</th>
                            <th class="px-5 py-3 text-left">Perangkat</th>
                            <th class="px-5 py-3 text-left">Ditambahkan</th>
                            <th class="px-5 py-3 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="machine in machines.data"
                            :key="machine.id"
                            class="hover:bg-muted/30 border-t align-top"
                        >
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="bg-primary/10 text-primary flex size-9 shrink-0 items-center justify-center rounded-lg"
                                    >
                                        <Monitor class="size-4" />
                                    </div>
                                    <div>
                                        <p class="font-semibold">
                                            {{ machine.name }}
                                        </p>
                                        <p
                                            v-if="machine.location_name"
                                            class="text-muted-foreground mt-0.5 text-xs"
                                        >
                                            {{ machine.location_name }}
                                        </p>
                                        <p
                                            v-if="machine.open_shift_operator"
                                            class="mt-0.5 text-xs font-medium text-amber-700"
                                        >
                                            Dipakai
                                            {{ machine.open_shift_operator }}
                                        </p>
                                        <p
                                            v-else-if="machine.has_open_shift"
                                            class="mt-0.5 text-xs font-medium text-amber-700"
                                        >
                                            Shift sedang berjalan
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="border-primary/20 bg-primary/5 text-primary rounded-full border px-2.5 py-1 text-xs font-semibold tracking-wide"
                                    >{{ machine.code }}</span
                                >
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                <template v-if="machine.has_device_token">
                                    <p class="text-foreground font-medium">
                                        Token ••••{{
                                            machine.device_token_hint
                                        }}
                                    </p>
                                    <p class="mt-1 text-xs">
                                        {{
                                            machine.device_last_used_at
                                                ? `Terhubung ${machine.device_last_used_at}`
                                                : 'Belum pernah terhubung'
                                        }}
                                    </p>
                                    <p class="mt-1 text-xs">
                                        {{
                                            machine.is_device_assigned
                                                ? 'Sudah terhubung'
                                                : 'Belum digunakan'
                                        }}
                                        <template
                                            v-if="
                                                machine.device_token_expires_at
                                            "
                                        >
                                            · berlaku sampai
                                            {{
                                                machine.device_token_expires_at
                                            }}
                                        </template>
                                    </p>
                                </template>
                                <span v-else>Belum ada token</span>
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                {{ machine.created_at || '—' }}
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        @click="openDeviceToken(machine)"
                                    >
                                        <KeyRound class="size-4" />
                                        {{
                                            machine.has_device_token
                                                ? 'Ganti token'
                                                : 'Buat token'
                                        }}
                                    </Button>
                                    <Button
                                        v-if="machine.has_device_token"
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Cabut akses ${machine.name}`"
                                        @click="revokeDeviceToken(machine)"
                                    >
                                        <Unplug class="size-4" />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Ubah ${machine.name}`"
                                        @click="openEdit(machine)"
                                        ><Pencil class="size-4"
                                    /></Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Hapus ${machine.name}`"
                                        @click="deleteMachine(machine)"
                                    >
                                        <Trash class="size-4"
                                    /></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!machines.data.length">
                            <td colspan="5" class="px-5 py-16 text-center">
                                <Monitor
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <p class="mt-3 font-semibold">
                                    Mesin tidak ditemukan
                                </p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah pencarian atau tambah mesin baru.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="machines.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ machines.from }}–{{ machines.to }} dari
                    {{ machines.total }}
                </p>
                <div class="flex gap-1">
                    <Button
                        v-for="link in machines.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        :class="link.active && 'border-primary text-primary'"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4"
                            />
                            <ChevronRight
                                v-else-if="isNextLink(link.label)"
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4"
                            />
                            <ChevronRight v-else class="size-4" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>

        <Dialog v-model:open="createOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Tambah mesin POS</DialogTitle>
                    <DialogDescription>
                        Mesin baru langsung muncul di pilihan masuk kasir.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitCreate">
                    <div class="app-form-field">
                        <Label for="machine-location" required>Lokasi</Label>
                        <CustomSelect
                            id="machine-location"
                            v-model="createForm.location_id"
                            :options="locationOptions"
                        />
                        <InputError :message="createForm.errors.location_id" />
                    </div>
                    <div class="app-form-field">
                        <Label for="machine-name" required>Nama</Label>
                        <Input
                            id="machine-name"
                            v-model="createForm.name"
                            placeholder="contoh: Kasir depan"
                        />
                        <InputError :message="createForm.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="machine-code" required>Nomor mesin</Label>
                        <Input
                            id="machine-code"
                            v-model="createForm.code"
                            placeholder="contoh: POS-02"
                            class="uppercase"
                        />
                        <p class="text-muted-foreground text-xs leading-5">
                            Huruf, angka, titik, strip, atau garis bawah. Kasir
                            memilih nomor ini saat masuk.
                        </p>
                        <InputError :message="createForm.errors.code" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="createOpen = false"
                            >Batal</Button
                        >
                        <Button type="submit" :disabled="createForm.processing"
                            ><Plus class="size-4" />Simpan mesin</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="editOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Ubah mesin POS</DialogTitle>
                    <DialogDescription>
                        Ubah nama atau nomor mesin. Hapus mesin yang tidak
                        digunakan lagi.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitEdit">
                    <div class="app-form-field">
                        <Label for="edit-machine-location" required
                            >Lokasi</Label
                        >
                        <CustomSelect
                            id="edit-machine-location"
                            v-model="editForm.location_id"
                            :options="locationOptions"
                        />
                        <InputError :message="editForm.errors.location_id" />
                    </div>
                    <div class="app-form-field">
                        <Label for="edit-machine-name" required>Nama</Label>
                        <Input id="edit-machine-name" v-model="editForm.name" />
                        <InputError :message="editForm.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="edit-machine-code" required
                            >Nomor mesin</Label
                        >
                        <Input
                            id="edit-machine-code"
                            v-model="editForm.code"
                            class="uppercase"
                        />
                        <InputError :message="editForm.errors.code" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="editOpen = false"
                            >Batal</Button
                        >
                        <Button type="submit" :disabled="editForm.processing"
                            ><Save class="size-4" />Simpan perubahan</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="tokenOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Device Token</DialogTitle>
                    <DialogDescription>
                        <p v-html="tokenModalCopy.description" />
                    </DialogDescription>
                </DialogHeader>
                <div class="app-form-stack">
                    <div v-if="generatedToken" class="app-form-field">
                        <Label for="generated-device-token">Device Token</Label>
                        <div class="flex gap-2">
                            <Input
                                id="generated-device-token"
                                :model-value="generatedToken"
                                readonly
                                class="font-mono text-xs"
                                @focus="selectToken"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                :aria-label="
                                    tokenCopied ? 'Disalin' : 'Salin token'
                                "
                                @click="copyDeviceToken"
                            >
                                <Check v-if="tokenCopied" class="size-4" />
                                <Copy v-else class="size-4" />
                            </Button>
                        </div>
                        <p class="text-muted-foreground text-xs leading-5">
                            Token hanya ditampilkan sekali. Simpan sebelum
                            menutup dialog.
                        </p>
                    </div>
                    <p v-else class="text-muted-foreground text-sm leading-6">
                        {{ tokenModalCopy.body ?? '' }}
                    </p>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="tokenOpen = false"
                        >Batal</Button
                    >
                    <Button
                        type="button"
                        :disabled="generatingToken"
                        @click="generateDeviceToken"
                    >
                        <KeyRound class="size-4" />
                        {{
                            selectedMachine?.has_device_token
                                ? 'Ganti token'
                                : 'Buat token'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </main>
</template>
