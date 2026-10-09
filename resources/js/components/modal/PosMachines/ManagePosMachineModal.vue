<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    Copy,
    KeyRound,
    MapPin,
    Monitor,
    Settings,
    ShieldCheck,
    Trash2,
    Unplug,
    Users,
} from '@lucide/vue';
import { REGEXP_ONLY_DIGITS } from 'vue-input-otp';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { errorMessage, http } from '@/services/api';

export type PosMachineFormValue = {
    id: number;
    name: string;
    code: string;
    location_id: number | null;
    assigned_users_only: boolean;
    user_ids: number[];
    has_open_shift: boolean;
    has_supervisor_pin: boolean;
    supervisor_pin_changed_label: string | null;
    has_device_token: boolean;
    device_token_label: string;
    device_connection_label: string | null;
};

export type PosMachineModalTab = 'details' | 'access' | 'settings';

export type PosMachineLocationOption = {
    id: number;
    name: string;
    code: string;
    option_label: string;
};

export type PosMachineCashierOption = {
    id: number;
    name: string;
    username: string;
    location_id: number | null;
    avatar_url: string | null;
    initials: string;
    is_active: boolean;
};

const props = defineProps<{
    open: boolean;
    machine: PosMachineFormValue | null;
    locations: PosMachineLocationOption[];
    cashiers: PosMachineCashierOption[];
    defaultLocationId: number | null;
    initialTab?: PosMachineModalTab;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    delete: [machine: PosMachineFormValue];
    'revoke-device': [machine: PosMachineFormValue];
}>();

const allTabs = [
    { id: 'details', label: 'Detail', icon: Monitor },
    { id: 'access', label: 'Akses kasir', icon: Users },
    { id: 'settings', label: 'Pengaturan', icon: Settings, separated: true },
] as const;
type TabId = PosMachineModalTab;

const tabFields: Partial<Record<TabId, string[]>> = {
    details: ['name', 'code', 'supervisor_pin'],
    access: ['location_id', 'assigned_users_only', 'user_ids'],
};

const accessModes = [
    {
        value: false,
        label: 'Semua kasir di lokasi',
        description:
            'Setiap kasir yang bertugas di lokasi ini dapat masuk, termasuk kasir baru.',
    },
    {
        value: true,
        label: 'Hanya kasir terpilih',
        description:
            'Hanya kasir yang dicentang di bawah yang dapat masuk ke mesin ini.',
    },
] as const;

const page = usePage();
const activeTab = ref<TabId>('details');
const generatedToken = ref<string | null>(null);
const generatingToken = ref(false);
const tokenCopied = ref(false);

const form = useForm({
    location_id: '',
    name: '',
    code: '',
    supervisor_pin: '',
    assigned_users_only: false,
    user_ids: [] as number[],
});

const dialogOpen = computed({
    get: () => props.open,
    set: (value: boolean) => emit('update:open', value),
});
const isEditing = computed(() => props.machine !== null);
const pinRequired = computed(() => !props.machine?.has_supervisor_pin);
const pinHint = computed(() => {
    const machine = props.machine;
    if (!machine) {
        return 'Dipakai untuk membuka Menu Inventory di aplikasi kasir.';
    }
    if (!machine.has_supervisor_pin) {
        return 'Mesin ini belum punya PIN. Menu Inventory di aplikasi kasir terkunci sampai PIN diatur.';
    }
    const changed = machine.supervisor_pin_changed_label;
    return changed
        ? `Kosongkan jika tidak diganti. Terakhir diubah ${changed}.`
        : 'Kosongkan jika tidak diganti.';
});
const tabs = computed(() =>
    allTabs.filter((tab) => tab.id !== 'settings' || isEditing.value),
);
const headerSubtitle = computed(
    () => form.name.trim() || props.machine?.name || 'Mesin baru',
);
const locationOptions = computed(() =>
    props.locations.map((location) => ({
        value: String(location.id),
        label: location.option_label,
    })),
);
const locationCashiers = computed(() =>
    props.cashiers.filter(
        (cashier) => String(cashier.location_id) === form.location_id,
    ),
);
const selectedLocationName = computed(
    () =>
        props.locations.find(
            (location) => String(location.id) === form.location_id,
        )?.name ?? 'lokasi ini',
);

function tabHasError(tab: TabId): boolean {
    const fields = tabFields[tab] ?? [];
    return Object.keys(form.errors).some((key) =>
        fields.some((field) => key === field || key.startsWith(`${field}.`)),
    );
}

function userIdsError(): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;
    return (
        errors.user_ids ??
        Object.entries(errors).find(([key]) => key.startsWith('user_ids.'))?.[1]
    );
}

function initialLocationId(): string {
    const candidates = [
        props.defaultLocationId,
        page.props.saas?.location?.id,
        props.locations[0]?.id,
    ];
    const match = candidates.find(
        (id) =>
            id != null &&
            props.locations.some((location) => location.id === id),
    );
    return match != null ? String(match) : '';
}

watch([() => props.open, () => props.machine?.id], ([open]) => {
    generatedToken.value = null;
    tokenCopied.value = false;
    if (!open) return;
    const machine = props.machine;
    activeTab.value =
        props.initialTab === 'settings' && !machine
            ? 'details'
            : (props.initialTab ?? 'details');
    form.reset();
    form.clearErrors();
    if (!machine) {
        form.location_id = initialLocationId();
        return;
    }
    form.location_id = machine.location_id ? String(machine.location_id) : '';
    form.name = machine.name;
    form.code = machine.code;
    form.assigned_users_only = machine.assigned_users_only;
    form.user_ids = [...machine.user_ids];
});

watch(
    () => form.location_id,
    () => {
        const allowed = new Set(
            locationCashiers.value.map((cashier) => cashier.id),
        );
        form.user_ids = form.user_ids.filter((id) => allowed.has(id));
    },
);

function toggleCashier(
    cashierId: number,
    checked: boolean | 'indeterminate',
): void {
    form.user_ids =
        checked === true
            ? [...new Set([...form.user_ids, cashierId])]
            : form.user_ids.filter((id) => id !== cashierId);
}

async function generateDeviceToken(): Promise<void> {
    const machine = props.machine;
    if (!machine || generatingToken.value) return;
    if (machine.has_device_token) {
        const confirmed = await confirmDialog({
            title: 'Ganti token perangkat?',
            description: machine.has_open_shift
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
            `/pos-machines/${machine.id}/device-token`,
        );
        generatedToken.value = response.data.token;
        tokenCopied.value = false;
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

function requestRevokeDevice(machine: PosMachineFormValue): void {
    generatedToken.value = null;
    emit('revoke-device', machine);
}

function submit(): void {
    const machine = props.machine;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
        onError: () => {
            const tab = (['details', 'access'] as TabId[]).find(tabHasError);
            if (tab) activeTab.value = tab;
        },
    };
    form.transform((data) => ({
        ...data,
        user_ids: data.assigned_users_only ? data.user_ids : [],
    }));
    if (machine) {
        form.put(`/pos-machines/${machine.id}`, options);
    } else {
        form.post('/pos-machines', options);
    }
}
</script>

<template>
    <Dialog v-model:open="dialogOpen">
        <DialogContent
            class="flex max-h-[92vh] min-h-[50vh] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-h-[95vh] sm:min-h-[70vh] sm:max-w-4xl!"
            :show-close-button="false"
        >
            <DialogHeader class="border-b px-4 py-4 text-left sm:px-6">
                <div
                    class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="bg-primary/10 text-primary flex size-10 shrink-0 items-center justify-center rounded-xl"
                        >
                            <Monitor class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <DialogTitle
                                class="text-lg font-semibold tracking-tight sm:text-xl"
                            >
                                {{
                                    isEditing
                                        ? 'Kelola mesin POS'
                                        : 'Tambah mesin POS'
                                }}
                            </DialogTitle>
                            <p class="text-muted-foreground truncate text-sm">
                                {{ headerSubtitle }}
                            </p>
                        </div>
                    </div>
                    <div class="hidden shrink-0 gap-2 md:flex">
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialogOpen = false"
                            >Batal</Button
                        >
                        <Button
                            type="button"
                            :disabled="form.processing"
                            @click="submit"
                        >
                            {{ isEditing ? 'Simpan' : 'Tambah mesin' }}
                        </Button>
                    </div>
                </div>
                <DialogDescription class="sr-only">
                    Detail mesin POS, kasir yang boleh memakai mesin, dan
                    pengaturan perangkat.
                </DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div
                    class="flex flex-col gap-4 px-4 py-4 md:flex-row md:items-start md:gap-6 md:px-6"
                >
                    <nav
                        class="bg-muted flex h-fit w-full shrink-0 gap-1 self-start overflow-x-auto rounded-xl p-1.5 md:sticky md:top-2 md:w-52 md:flex-col"
                        aria-label="Bagian mesin POS"
                    >
                        <template v-for="tab in tabs" :key="tab.id">
                            <div
                                v-if="'separated' in tab"
                                class="bg-border h-5 w-px shrink-0 self-center md:my-1 md:h-px md:w-full"
                                role="separator"
                                aria-hidden="true"
                            />
                            <button
                                type="button"
                                class="focus-visible:ring-primary/40 flex shrink-0 cursor-pointer items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:outline-none"
                                :class="
                                    activeTab === tab.id
                                        ? 'text-primary bg-white shadow-sm'
                                        : 'text-muted-foreground hover:bg-white/70'
                                "
                                :aria-current="
                                    activeTab === tab.id ? 'page' : undefined
                                "
                                @click="activeTab = tab.id"
                            >
                                <component
                                    :is="tab.icon"
                                    class="size-4 shrink-0"
                                />
                                <span class="truncate">{{ tab.label }}</span>
                                <span
                                    v-if="tabHasError(tab.id)"
                                    class="bg-destructive ml-auto size-2 shrink-0 rounded-full"
                                    aria-label="Ada kesalahan"
                                />
                            </button>
                        </template>
                    </nav>

                    <div class="min-w-0 flex-1">
                        <div
                            v-show="activeTab === 'details'"
                            class="space-y-8 pb-4"
                        >
                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <Monitor class="size-4" />
                                    </span>
                                    Informasi mesin
                                </h2>
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="app-form-field">
                                        <Label for="machine-name" required
                                            >Nama Mesin</Label
                                        >
                                        <Input
                                            id="machine-name"
                                            v-model="form.name"
                                            placeholder="contoh: Kasir depan"
                                        />
                                        <InputError
                                            :message="form.errors.name"
                                        />
                                    </div>
                                    <div class="app-form-field">
                                        <Label for="machine-code" required
                                            >Kode Mesin</Label
                                        >
                                        <Input
                                            id="machine-code"
                                            v-model="form.code"
                                            placeholder="contoh: POS-02"
                                            class="uppercase"
                                        />
                                        <p
                                            class="text-muted-foreground text-xs leading-5"
                                        >
                                            Huruf, angka, titik, strip, atau
                                            garis bawah. Kasir memilih kode ini
                                            saat masuk.
                                        </p>
                                        <InputError
                                            :message="form.errors.code"
                                        />
                                    </div>
                                </div>
                            </section>

                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <ShieldCheck class="size-4" />
                                    </span>
                                    PIN Supervisor
                                </h2>
                                <div class="app-form-field">
                                    <Label
                                        for="machine-supervisor-pin"
                                        :required="pinRequired"
                                        >{{
                                            pinRequired
                                                ? 'PIN Supervisor'
                                                : 'PIN Supervisor baru'
                                        }}</Label
                                    >
                                    <InputOTP
                                        id="machine-supervisor-pin"
                                        v-model="form.supervisor_pin"
                                        :maxlength="6"
                                        :pattern="REGEXP_ONLY_DIGITS"
                                        inputmode="numeric"
                                        autocomplete="off"
                                    >
                                        <InputOTPGroup>
                                            <InputOTPSlot
                                                v-for="index in 6"
                                                :key="index"
                                                :index="index - 1"
                                                class="size-11 text-base"
                                                :aria-invalid="
                                                    !!form.errors.supervisor_pin
                                                "
                                            />
                                        </InputOTPGroup>
                                    </InputOTP>
                                    <p
                                        class="text-muted-foreground text-xs leading-5"
                                    >
                                        {{ pinHint }}
                                    </p>
                                    <InputError
                                        :message="form.errors.supervisor_pin"
                                    />
                                </div>
                            </section>
                        </div>

                        <div
                            v-show="activeTab === 'access'"
                            class="space-y-8 pb-4"
                        >
                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <MapPin class="size-4" />
                                    </span>
                                    Lokasi
                                </h2>
                                <div class="app-form-field">
                                    <Label for="machine-location" required
                                        >Lokasi mesin</Label
                                    >
                                    <CustomSelect
                                        id="machine-location"
                                        v-model="form.location_id"
                                        :options="locationOptions"
                                        placeholder="Pilih lokasi"
                                        :teleport-to="false"
                                    />
                                    <p
                                        class="text-muted-foreground text-xs leading-5"
                                    >
                                        Hanya kasir yang bertugas di lokasi ini
                                        yang dapat masuk ke mesin.
                                    </p>
                                    <InputError
                                        :message="form.errors.location_id"
                                    />
                                </div>
                            </section>

                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <Users class="size-4" />
                                    </span>
                                    Siapa yang boleh memakai mesin ini
                                </h2>
                                <div
                                    v-if="machine?.has_open_shift"
                                    class="flex items-center gap-3 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3"
                                >
                                    <Users
                                        class="size-4 shrink-0 text-amber-600"
                                    />
                                    <p class="text-sm text-amber-800">
                                        Shift sedang berjalan. Kasir yang sedang
                                        bertugas tidak dapat dicabut aksesnya
                                        sampai Shift ditutup.
                                    </p>
                                </div>
                                <div
                                    class="grid gap-3 sm:grid-cols-2"
                                    role="radiogroup"
                                    aria-label="Akses kasir"
                                >
                                    <button
                                        v-for="mode in accessModes"
                                        :key="String(mode.value)"
                                        type="button"
                                        role="radio"
                                        :aria-checked="
                                            form.assigned_users_only ===
                                            mode.value
                                        "
                                        class="focus-visible:ring-primary/40 hover:border-primary/40 flex cursor-pointer flex-col items-start gap-2 rounded-xl border bg-white px-4 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none"
                                        :class="
                                            form.assigned_users_only ===
                                            mode.value
                                                ? 'border-primary bg-primary/5'
                                                : 'border-border'
                                        "
                                        @click="
                                            form.assigned_users_only =
                                                mode.value
                                        "
                                    >
                                        <span
                                            class="flex w-full items-center justify-between gap-2"
                                        >
                                            <span
                                                class="text-sm font-semibold"
                                                >{{ mode.label }}</span
                                            >
                                            <span
                                                class="flex size-5 shrink-0 items-center justify-center rounded-full border"
                                                :class="
                                                    form.assigned_users_only ===
                                                    mode.value
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border'
                                                "
                                            >
                                                <Check
                                                    v-if="
                                                        form.assigned_users_only ===
                                                        mode.value
                                                    "
                                                    class="size-3"
                                                />
                                            </span>
                                        </span>
                                        <span
                                            class="text-muted-foreground text-xs leading-5"
                                        >
                                            {{ mode.description }}
                                        </span>
                                    </button>
                                </div>
                                <InputError
                                    :message="form.errors.assigned_users_only"
                                />
                            </section>

                            <section
                                v-if="form.assigned_users_only"
                                class="space-y-5"
                            >
                                <div
                                    v-if="locationCashiers.length === 0"
                                    class="text-muted-foreground rounded-xl border border-dashed px-4 py-3 text-sm"
                                >
                                    Belum ada kasir yang bertugas di
                                    {{ selectedLocationName }}. Tambahkan kasir
                                    di
                                    <Link
                                        href="/team"
                                        class="text-primary font-medium underline-offset-4 hover:underline"
                                        >Akses pengguna</Link
                                    >.
                                </div>
                                <div v-else class="app-form-field">
                                    <Label required
                                        >Kasir di
                                        {{ selectedLocationName }}</Label
                                    >
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label
                                            v-for="cashier in locationCashiers"
                                            :key="cashier.id"
                                            class="flex cursor-pointer items-center gap-3 rounded-xl border bg-white p-3 transition-colors"
                                            :class="
                                                form.user_ids.includes(
                                                    cashier.id,
                                                )
                                                    ? 'border-primary bg-primary/5'
                                                    : 'hover:border-primary/40'
                                            "
                                        >
                                            <Checkbox
                                                :model-value="
                                                    form.user_ids.includes(
                                                        cashier.id,
                                                    )
                                                "
                                                @update:model-value="
                                                    (value) =>
                                                        toggleCashier(
                                                            cashier.id,
                                                            value,
                                                        )
                                                "
                                            />
                                            <Avatar
                                                class="size-8 shrink-0 overflow-hidden rounded-full"
                                            >
                                                <AvatarImage
                                                    v-if="cashier.avatar_url"
                                                    :src="cashier.avatar_url"
                                                    :alt="cashier.name"
                                                />
                                                <AvatarFallback
                                                    class="bg-primary/10 text-primary text-xs font-semibold"
                                                >
                                                    {{ cashier.initials }}
                                                </AvatarFallback>
                                            </Avatar>
                                            <span class="min-w-0 flex-1">
                                                <span
                                                    class="flex items-center gap-1.5"
                                                >
                                                    <span
                                                        class="truncate text-sm font-medium"
                                                        >{{
                                                            cashier.name
                                                        }}</span
                                                    >
                                                    <span
                                                        v-if="
                                                            !cashier.is_active
                                                        "
                                                        class="bg-muted text-muted-foreground shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold"
                                                        >Nonaktif</span
                                                    >
                                                </span>
                                                <span
                                                    class="text-muted-foreground mt-0.5 block truncate text-xs"
                                                >
                                                    {{ cashier.username }}
                                                </span>
                                            </span>
                                        </label>
                                    </div>
                                    <p
                                        class="text-muted-foreground text-xs leading-5"
                                    >
                                        Kasir yang tidak dicentang langsung
                                        dikeluarkan dari mesin ini setelah
                                        disimpan.
                                    </p>
                                    <InputError :message="userIdsError()" />
                                </div>
                            </section>
                        </div>

                        <div
                            v-if="machine"
                            v-show="activeTab === 'settings'"
                            class="space-y-8 pb-4"
                        >
                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <KeyRound class="size-4" />
                                    </span>
                                    Perangkat
                                </h2>
                                <div
                                    class="flex flex-col gap-4 rounded-2xl border bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div class="flex items-center">
                                        <div>
                                            <p class="text-sm font-medium">
                                                {{ machine.device_token_label }}
                                            </p>
                                            <p
                                                class="text-muted-foreground text-xs"
                                            >
                                                {{
                                                    machine.device_connection_label ??
                                                    'Buat token untuk menghubungkan aplikasi kasir ke mesin ini.'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 gap-2">
                                        <Button
                                            v-if="machine.has_device_token"
                                            type="button"
                                            variant="outline"
                                            @click="
                                                requestRevokeDevice(machine)
                                            "
                                        >
                                            <Unplug class="size-4" />
                                            Cabut akses
                                        </Button>
                                        <Button
                                            type="button"
                                            :variant="
                                                machine.has_device_token
                                                    ? 'outline'
                                                    : 'default'
                                            "
                                            :disabled="generatingToken"
                                            @click="generateDeviceToken"
                                        >
                                            <KeyRound class="size-4" />
                                            {{
                                                machine.has_device_token
                                                    ? 'Ganti token'
                                                    : 'Buat token'
                                            }}
                                        </Button>
                                    </div>
                                </div>
                                <p
                                    v-if="
                                        machine.has_device_token &&
                                        !generatedToken
                                    "
                                    class="text-muted-foreground -mt-2 text-xs leading-5"
                                >
                                    Mengganti token mencabut akses perangkat
                                    lama dan menutup Shift yang sedang berjalan
                                    secara otomatis.
                                </p>
                                <div
                                    v-if="generatedToken"
                                    class="border-primary/30 bg-primary/5 app-form-field rounded-2xl border px-5 py-4"
                                >
                                    <Label for="generated-device-token"
                                        >Token perangkat baru</Label
                                    >
                                    <div class="flex gap-2">
                                        <Input
                                            id="generated-device-token"
                                            :model-value="generatedToken"
                                            readonly
                                            class="bg-white font-mono text-xs"
                                            @focus="selectToken"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="field"
                                            class="shrink-0"
                                            @click="copyDeviceToken"
                                        >
                                            <Check
                                                v-if="tokenCopied"
                                                class="size-4"
                                            />
                                            <Copy v-else class="size-4" />
                                            {{
                                                tokenCopied
                                                    ? 'Disalin'
                                                    : 'Salin'
                                            }}
                                        </Button>
                                    </div>
                                    <p
                                        class="text-muted-foreground text-xs leading-5"
                                    >
                                        Masukkan token ini di aplikasi kasir.
                                        Token hanya ditampilkan sekali dan
                                        berlaku untuk satu perangkat.
                                    </p>
                                </div>
                            </section>

                            <section class="space-y-4">
                                <div
                                    class="flex flex-col gap-4 rounded-2xl border border-red-200 bg-red-50/40 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div>
                                        <p
                                            class="text-sm font-semibold text-red-700"
                                        >
                                            Hapus mesin
                                        </p>
                                        <p
                                            class="text-muted-foreground mt-0.5 text-xs"
                                        >
                                            Mesin tidak dapat dipakai lagi dan
                                            Shift yang berjalan ditutup
                                            otomatis. Riwayat Shift dan
                                            transaksi tetap tersimpan.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="shrink-0 border-red-200 text-red-600 hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                                        @click="emit('delete', machine)"
                                    >
                                        <Trash2 class="size-4" />
                                        Hapus mesin
                                    </Button>
                                </div>
                            </section>
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="flex shrink-0 items-center gap-2 border-t bg-white px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:hidden"
            >
                <Button
                    type="button"
                    variant="outline"
                    class="h-11 flex-1"
                    @click="dialogOpen = false"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    class="h-11 flex-1"
                    :disabled="form.processing"
                    @click="submit"
                >
                    {{ isEditing ? 'Simpan' : 'Tambah mesin' }}
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
