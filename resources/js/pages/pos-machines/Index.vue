<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    KeyRound,
    Monitor,
    Pencil,
    Plus,
    Search,
    Trash2,
    Unplug,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/form/CustomSelect.vue';
import ManagePosMachineModal, {
    type PosMachineCashierOption,
    type PosMachineFormValue,
    type PosMachineLocationOption,
    type PosMachineModalTab,
} from '@/components/modal/PosMachines/ManagePosMachineModal.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { notifySuccess } from '@/lib/notify';
import { errorMessage, http } from '@/services/api';

type PosMachineRow = PosMachineFormValue & {
    location_name: string | null;
    access_summary: string;
    open_shift_operator: string | null;
    device_validity_label: string | null;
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
        location_id?: number | null;
    };
    active_count: number;
    max_active_pos_machines: number;
    seat_limit_message: string;
    locations: PosMachineLocationOption[];
    cashiers: PosMachineCashierOption[];
}>();

const locationFilterOptions = computed(() => [
    { value: 'all', label: 'Semua lokasi' },
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: location.name,
    })),
]);
const filters = reactive({
    search: props.filters.search ?? '',
    location: props.filters.location_id
        ? String(props.filters.location_id)
        : 'all',
});
const modalOpen = ref(false);
const modalTab = ref<PosMachineModalTab>('details');
const selectedMachineId = ref<number | null>(null);
const selectedMachine = computed(
    () =>
        props.machines.data.find(
            (machine) => machine.id === selectedMachineId.value,
        ) ?? null,
);
const atSeatLimit = computed(
    () => props.active_count >= props.max_active_pos_machines,
);
const defaultLocationId = computed(() =>
    filters.location === 'all' ? null : Number(filters.location),
);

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
            location_id:
                filters.location === 'all' ? undefined : filters.location,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters(): void {
    filters.search = '';
    filters.location = 'all';
    applyFilters();
}

function openCreate(): void {
    selectedMachineId.value = null;
    modalTab.value = 'details';
    modalOpen.value = true;
}

function openEdit(
    machine: PosMachineRow,
    tab: PosMachineModalTab = 'details',
): void {
    selectedMachineId.value = machine.id;
    modalTab.value = tab;
    modalOpen.value = true;
}

async function deleteMachine(machine: PosMachineFormValue): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Hapus mesin POS?',
        description: `${machine.name} akan dihapus dari daftar mesin POS. Riwayat Shift tetap tersimpan.`,
        warning: machine.has_open_shift
            ? 'Shift yang sedang berjalan di mesin ini akan ditutup otomatis.'
            : undefined,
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
            modalOpen.value = false;
            notifySuccess('Mesin POS berhasil dihapus.');
        },
        onError: (errors) =>
            toast.error(
                String(errors.machine ?? 'Mesin POS belum dapat dihapus.'),
            ),
    });
}

async function revokeDeviceToken(machine: PosMachineFormValue): Promise<void> {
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
                    Shift terbuka hanya boleh berjalan di satu mesin.
                </p>
            </div>
            <Button v-if="!atSeatLimit" @click="openCreate">
                <Plus class="size-4" />Tambah mesin
            </Button>
        </header>

        <div
            v-if="atSeatLimit"
            class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 sm:flex-row sm:items-center sm:justify-between"
            role="status"
        >
            <span>{{ seat_limit_message }}</span>
            <Button size="sm" as-child class="shrink-0">
                <Link href="/settings/subscription">
                    Tambah kapasitas
                    <ArrowRight />
                </Link>
            </Button>
        </div>

        <section class="app-card p-5">
            <form
                class="grid gap-4 md:items-end"
                :class="
                    locations.length > 1
                        ? 'md:grid-cols-[minmax(220px,1fr)_220px_auto]'
                        : 'md:grid-cols-[minmax(220px,1fr)_auto]'
                "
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
                <div v-if="locations.length > 1" class="app-form-field">
                    <Label for="machine-location-filter">Lokasi</Label>
                    <CustomSelect
                        id="machine-location-filter"
                        v-model="filters.location"
                        :options="locationFilterOptions"
                    />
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
                <table class="w-full min-w-240 text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Mesin</th>
                            <th class="px-5 py-3 text-left">Nomor</th>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-left">Akses kasir</th>
                            <th class="px-5 py-3 text-left">Perangkat</th>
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
                                    class="border-primary/20 bg-primary/5 text-primary rounded-full border px-2.5 py-1 text-xs font-semibold tracking-wide whitespace-nowrap"
                                    >{{ machine.code }}</span
                                >
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                {{ machine.location_name || '—' }}
                            </td>
                            <td class="max-w-60 px-5 py-4">
                                <span
                                    class="line-clamp-2"
                                    :class="
                                        machine.assigned_users_only
                                            ? 'text-foreground font-medium'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ machine.access_summary }}</span
                                >
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                <p
                                    :class="
                                        machine.has_device_token &&
                                        'text-foreground font-medium'
                                    "
                                >
                                    {{ machine.device_token_label }}
                                </p>
                                <p
                                    v-if="machine.device_connection_label"
                                    class="mt-1 text-xs"
                                >
                                    {{ machine.device_connection_label }}
                                </p>
                                <p
                                    v-if="machine.device_validity_label"
                                    class="mt-1 text-xs"
                                >
                                    {{ machine.device_validity_label }}
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        @click="openEdit(machine, 'settings')"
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
                                        :aria-label="`Kelola ${machine.name}`"
                                        @click="openEdit(machine)"
                                        ><Pencil class="size-4"
                                    /></Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Hapus ${machine.name}`"
                                        @click="deleteMachine(machine)"
                                    >
                                        <Trash2 class="size-4"
                                    /></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!machines.data.length">
                            <td colspan="6" class="px-5 py-16 text-center">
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

        <ManagePosMachineModal
            v-model:open="modalOpen"
            :machine="selectedMachine"
            :locations="locations"
            :cashiers="cashiers"
            :default-location-id="defaultLocationId"
            :initial-tab="modalTab"
            @delete="deleteMachine"
            @revoke-device="revokeDeviceToken"
        />
    </main>
</template>
