<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Archive,
    Check,
    Copy,
    KeyRound,
    Monitor,
    Pencil,
    Plus,
    Save,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { notifySuccess } from '@/lib/notify';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
    is_active: boolean;
    has_open_shift: boolean;
    open_shift_operator: string | null;
    has_device_token: boolean;
    device_token_hint: string | null;
    device_token_rotated_at: string | null;
    device_last_used_at: string | null;
    created_at: string | null;
};

const props = defineProps<{
    machines: PosMachineRow[];
}>();
const createOpen = ref(false);
const editOpen = ref(false);
const archiveOpen = ref(false);
const tokenOpen = ref(false);
const generatedToken = ref<string | null>(null);
const generatingToken = ref(false);
const tokenCopied = ref(false);
const selectedMachine = ref<PosMachineRow | null>(null);
const createForm = useForm({
    name: '',
    code: '',
});
const editForm = useForm({
    name: '',
    code: '',
    is_active: true,
});
const activeCount = computed(
    () => props.machines.filter((machine) => machine.is_active).length,
);

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Mesin POS', href: '/pos-machines' }],
    },
});

function openCreate(): void {
    createForm.reset();
    createForm.clearErrors();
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
    editForm.is_active = machine.is_active;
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

function openArchive(machine: PosMachineRow): void {
    selectedMachine.value = machine;
    archiveOpen.value = true;
}

function archiveMachine(): void {
    if (!selectedMachine.value) return;
    router.delete(`/pos-machines/${selectedMachine.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            archiveOpen.value = false;
            notifySuccess('Mesin POS berhasil diarsipkan.');
        },
        onError: (errors) =>
            toast.error(
                String(errors.is_active ?? 'Mesin POS belum dapat diarsipkan.'),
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
            <Button @click="openCreate"
                ><Plus class="size-4" />Tambah mesin</Button
            >
        </header>

        <section class="app-card overflow-hidden">
            <div
                class="app-card-header flex items-center justify-between gap-4"
            >
                <div>
                    <h2 class="font-semibold">Daftar mesin</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ activeCount }} aktif dari {{ machines.length }}
                        mesin
                    </p>
                </div>
                <Monitor class="text-primary size-5" />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Mesin</th>
                            <th class="px-5 py-3 text-left">Nomor</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-left">Perangkat</th>
                            <th class="px-5 py-3 text-left">Ditambahkan</th>
                            <th class="px-5 py-3 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="machine in machines"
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
                                            v-if="machine.open_shift_operator"
                                            class="mt-0.5 text-xs font-medium text-amber-700 dark:text-amber-300"
                                        >
                                            Dipakai
                                            {{ machine.open_shift_operator }}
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
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center gap-2 font-medium"
                                    :class="
                                        machine.is_active
                                            ? 'text-emerald-700 dark:text-emerald-300'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :class="
                                            machine.is_active
                                                ? 'bg-emerald-500'
                                                : 'bg-slate-400'
                                        "
                                    />{{
                                        machine.is_active ? 'Aktif' : 'Nonaktif'
                                    }}
                                </span>
                                <p
                                    v-if="machine.has_open_shift"
                                    class="mt-2 text-xs font-medium text-amber-700 dark:text-amber-300"
                                >
                                    Shift sedang berjalan
                                </p>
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
                                        size="sm"
                                        :disabled="!machine.is_active"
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
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Ubah ${machine.name}`"
                                        @click="openEdit(machine)"
                                        ><Pencil class="size-4"
                                    /></Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Arsipkan ${machine.name}`"
                                        @click="openArchive(machine)"
                                        ><Archive class="size-4"
                                    /></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!machines.length">
                            <td colspan="6" class="px-5 py-16 text-center">
                                <Monitor
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <p class="mt-3 font-semibold">
                                    Belum ada mesin POS
                                </p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Tambahkan mesin agar kasir dapat memilih
                                    terminal saat masuk.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog v-model:open="createOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Tambah mesin POS</DialogTitle>
                    <DialogDescription>
                        Mesin baru langsung aktif dan muncul di pilihan masuk
                        kasir.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitCreate">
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
                        <Label for="machine-code" required>Nomor mesin</Label
                        ><Input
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
                    <DialogFooter
                        ><Button
                            type="button"
                            variant="outline"
                            @click="createOpen = false"
                            >Batal</Button
                        ><Button type="submit" :disabled="createForm.processing"
                            ><Plus class="size-4" />Simpan mesin</Button
                        ></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="editOpen">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle>Ubah mesin POS</DialogTitle
                    ><DialogDescription
                        >Mesin nonaktif tidak muncul di login kasir. Shift yang
                        masih terbuka harus ditutup dulu.</DialogDescription
                    ></DialogHeader
                >
                <form class="app-form-stack" @submit.prevent="submitEdit">
                    <div class="app-form-field">
                        <Label for="edit-machine-name" required>Nama</Label
                        ><Input
                            id="edit-machine-name"
                            v-model="editForm.name"
                        /><InputError :message="editForm.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="edit-machine-code" required
                            >Nomor mesin</Label
                        ><Input
                            id="edit-machine-code"
                            v-model="editForm.code"
                            class="uppercase"
                        /><InputError :message="editForm.errors.code" />
                    </div>
                    <label class="flex items-start gap-3 rounded-lg border p-4">
                        <Checkbox v-model="editForm.is_active" />
                        <span
                            ><span class="block text-sm font-semibold"
                                >Mesin aktif</span
                            ><span
                                class="text-muted-foreground mt-1 block text-xs"
                                >Nonaktifkan jika terminal rusak atau tidak
                                dipakai.</span
                            ></span
                        >
                    </label>
                    <InputError :message="editForm.errors.is_active" />
                    <DialogFooter
                        ><Button
                            type="button"
                            variant="outline"
                            @click="editOpen = false"
                            >Batal</Button
                        ><Button type="submit" :disabled="editForm.processing"
                            ><Save class="size-4" />Simpan perubahan</Button
                        ></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="archiveOpen">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle
                        >Arsipkan {{ selectedMachine?.name }}?</DialogTitle
                    ><DialogDescription
                        >Mesin tidak lagi muncul di login. Riwayat shift dan
                        penjualan tetap disimpan.</DialogDescription
                    ></DialogHeader
                >
                <div
                    v-if="selectedMachine?.has_open_shift"
                    class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-950 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    Shift pada mesin ini masih berjalan dan harus ditutup
                    terlebih dahulu.
                </div>
                <DialogFooter
                    ><Button variant="outline" @click="archiveOpen = false"
                        >Kembali</Button
                    ><Button
                        variant="destructive"
                        :disabled="selectedMachine?.has_open_shift"
                        @click="archiveMachine"
                        ><Archive class="size-4" />Arsipkan mesin</Button
                    ></DialogFooter
                >
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="tokenOpen">
            <DialogContent class="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle
                        >Token perangkat
                        {{ selectedMachine?.name }}</DialogTitle
                    >
                    <DialogDescription v-if="!generatedToken">
                        Token menghubungkan satu tablet dengan nomor mesin ini.
                        Mengganti token akan memutus sesi aplikasi yang sedang
                        aktif.
                    </DialogDescription>
                    <DialogDescription v-else>
                        Salin token sekarang. Setelah dialog ditutup, token
                        lengkap tidak dapat dilihat lagi.
                    </DialogDescription>
                </DialogHeader>

                <div v-if="generatedToken" class="space-y-3">
                    <Label for="generated-device-token">Token perangkat</Label>
                    <div class="flex gap-2">
                        <Input
                            id="generated-device-token"
                            :model-value="generatedToken"
                            readonly
                            class="font-mono text-xs"
                            @focus="selectToken"
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Salin token perangkat"
                            @click="copyDeviceToken"
                        >
                            <Check
                                v-if="tokenCopied"
                                class="text-primary size-4"
                            />
                            <Copy v-else class="size-4" />
                        </Button>
                    </div>
                    <p class="text-muted-foreground text-xs leading-5">
                        Masukkan nilai ini pada kolom Token perangkat di
                        aplikasi PrimaPOS Kasir bersama nomor mesin
                        {{ selectedMachine?.code }}.
                    </p>
                </div>

                <div
                    v-else
                    class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800"
                >
                    Pastikan tablet yang memakai token lama siap dikonfigurasi
                    ulang.
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="tokenOpen = false">
                        {{ generatedToken ? 'Selesai' : 'Batal' }}
                    </Button>
                    <Button
                        v-if="!generatedToken"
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
