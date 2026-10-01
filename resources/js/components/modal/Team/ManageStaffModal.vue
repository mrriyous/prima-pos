<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    Contact,
    ImagePlus,
    KeyRound,
    LogIn,
    MapPin,
    Settings,
    Shield,
    Trash2,
    UserCircle,
    Wallet,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import PasswordInput from '@/components/form/PasswordInput.vue';
import PhoneInput, {
    type Country,
    type PhoneData,
} from '@/components/form/PhoneInput.vue';
import PhotoCropperModal from '@/components/modal/PhotoCropperModal.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DatePicker } from '@/components/ui/date-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

export type StaffRole = 'admin' | 'manager' | 'cashier';

export type StaffFormValue = {
    id: number;
    name: string;
    username: string;
    email: string | null;
    phone: string | null;
    date_of_birth: string | null;
    gender: 'male' | 'female' | null;
    address: string | null;
    city: string | null;
    post_code: string | null;
    avatar_url: string | null;
    role: StaffRole;
    location_ids: number[];
    is_active: boolean;
    has_open_shift: boolean;
    is_current_user: boolean;
};

export type StaffLocationOption = {
    id: number;
    name: string;
    code: string;
    address_line: string;
};

const props = defineProps<{
    open: boolean;
    staff: StaffFormValue | null;
    locations: StaffLocationOption[];
    roleSummaries: Record<StaffRole, string[]>;
    phoneCountries: Country[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    delete: [staff: StaffFormValue];
}>();

const tabs = [
    { id: 'details', label: 'Detail', icon: UserCircle },
    { id: 'role-access', label: 'Peran & Akses', icon: Shield },
    { id: 'financial', label: 'Keuangan & Komisi', icon: Wallet },
    { id: 'settings', label: 'Pengaturan', icon: Settings, separated: true },
] as const;
type TabId = (typeof tabs)[number]['id'];

const tabFields: Partial<Record<TabId, string[]>> = {
    details: [
        'name',
        'email',
        'phone',
        'date_of_birth',
        'gender',
        'address',
        'city',
        'post_code',
        'avatar',
    ],
    'role-access': ['role', 'location_ids'],
    settings: ['is_active', 'username', 'password'],
};

const roleOrder: StaffRole[] = ['admin', 'manager', 'cashier'];
const roleLabels: Record<StaffRole, string> = {
    admin: 'Admin',
    manager: 'Manager',
    cashier: 'Kasir',
};
const genderOptions = [
    { value: 'male', label: 'Laki-laki' },
    { value: 'female', label: 'Perempuan' },
];

const page = usePage();
const activeTab = ref<TabId>('details');
const phone = ref<PhoneData | string>('');
const avatarPreviewUrl = ref<string | null>(null);
const avatarCropSrc = ref('');
const avatarCropFileName = ref('');
const avatarCropOpen = ref(false);

const form = useForm({
    name: '',
    username: '',
    email: '',
    phone: '',
    date_of_birth: '',
    gender: '',
    address: '',
    city: '',
    post_code: '',
    avatar: null as File | null,
    remove_avatar: false,
    role: 'cashier' as StaffRole,
    location_ids: [] as number[],
    is_active: true,
    password: '',
    password_confirmation: '',
});

const dialogOpen = computed({
    get: () => props.open,
    set: (value: boolean) => emit('update:open', value),
});
const isEditing = computed(() => props.staff !== null);
const canEditRole = computed(() => !props.staff?.is_current_user);
const displayAvatarUrl = computed(() => {
    if (avatarPreviewUrl.value) return avatarPreviewUrl.value;
    return form.remove_avatar ? null : (props.staff?.avatar_url ?? null);
});
const headerSubtitle = computed(
    () => form.name.trim() || props.staff?.name || 'Staf baru',
);
const today = new Date();

function tabHasError(tab: TabId): boolean {
    const fields = tabFields[tab] ?? [];
    return Object.keys(form.errors).some((key) =>
        fields.some((field) => key === field || key.startsWith(`${field}.`)),
    );
}

function locationError(): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;
    return (
        errors.location_ids ??
        Object.entries(errors).find(([key]) =>
            key.startsWith('location_ids.'),
        )?.[1]
    );
}

function defaultLocationIds(): number[] {
    if (props.locations.length === 1) return [props.locations[0].id];
    const activeId = page.props.saas?.location?.id;
    return activeId !== undefined &&
        props.locations.some((location) => location.id === activeId)
        ? [activeId]
        : [];
}

function resetAvatarState(): void {
    if (avatarCropSrc.value) URL.revokeObjectURL(avatarCropSrc.value);
    if (avatarPreviewUrl.value) URL.revokeObjectURL(avatarPreviewUrl.value);
    avatarCropSrc.value = '';
    avatarPreviewUrl.value = null;
    avatarCropFileName.value = '';
    avatarCropOpen.value = false;
}

watch(
    () => [props.open, props.staff] as const,
    ([open]) => {
        if (!open) {
            resetAvatarState();
            return;
        }
        activeTab.value = 'details';
        resetAvatarState();
        form.reset();
        form.clearErrors();
        const staff = props.staff;
        if (!staff) {
            phone.value = '';
            form.location_ids = defaultLocationIds();
            return;
        }
        form.name = staff.name;
        form.username = staff.username;
        form.email = staff.email ?? '';
        phone.value = staff.phone ?? '';
        form.date_of_birth = staff.date_of_birth ?? '';
        form.gender = staff.gender ?? '';
        form.address = staff.address ?? '';
        form.city = staff.city ?? '';
        form.post_code = staff.post_code ?? '';
        form.role = staff.role;
        form.location_ids = [...staff.location_ids];
        form.is_active = staff.is_active;
    },
);

function openAvatarCrop(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    if (avatarCropSrc.value) URL.revokeObjectURL(avatarCropSrc.value);
    avatarCropSrc.value = URL.createObjectURL(file);
    avatarCropFileName.value = file.name;
    avatarCropOpen.value = true;
    form.clearErrors('avatar');
}

function closeAvatarCrop(): void {
    if (avatarCropSrc.value) URL.revokeObjectURL(avatarCropSrc.value);
    avatarCropSrc.value = '';
    avatarCropFileName.value = '';
}

function onAvatarCropped(file: File): void {
    closeAvatarCrop();
    if (avatarPreviewUrl.value) URL.revokeObjectURL(avatarPreviewUrl.value);
    avatarPreviewUrl.value = URL.createObjectURL(file);
    form.avatar = file;
    form.remove_avatar = false;
}

function removeAvatar(): void {
    if (form.avatar) {
        if (avatarPreviewUrl.value) URL.revokeObjectURL(avatarPreviewUrl.value);
        avatarPreviewUrl.value = null;
        form.avatar = null;
        return;
    }
    form.remove_avatar = true;
}

function selectRole(role: StaffRole): void {
    if (!canEditRole.value) return;
    form.role = role;
    if (role === 'cashier' && form.location_ids.length > 1) {
        form.location_ids = [form.location_ids[0]];
    }
    if (role !== 'admin' && form.location_ids.length === 0) {
        form.location_ids = defaultLocationIds();
    }
}

function toggleLocation(
    locationId: number,
    checked: boolean | 'indeterminate',
): void {
    if (checked !== true) {
        form.location_ids = form.location_ids.filter((id) => id !== locationId);
        return;
    }
    form.location_ids =
        form.role === 'cashier'
            ? [locationId]
            : [...new Set([...form.location_ids, locationId])];
}

function submittedPhone(): string {
    if (typeof phone.value === 'object' && phone.value.phone_number_full) {
        return phone.value.phone_number_full;
    }
    return typeof phone.value === 'string'
        ? phone.value.replace(/\D/g, '')
        : '';
}

function submit(): void {
    form.phone = submittedPhone();
    const staff = props.staff;
    form.transform((data) => {
        const { avatar, ...rest } = data;
        return {
            ...rest,
            ...(avatar ? { avatar } : {}),
            location_ids: data.role === 'admin' ? [] : data.location_ids,
            ...(staff ? { _method: 'put' } : {}),
        };
    }).post(staff ? `/team/${staff.id}` : '/team', {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
        onError: () => {
            const tab = (
                ['details', 'role-access', 'settings'] as TabId[]
            ).find(tabHasError);
            if (tab) activeTab.value = tab;
        },
    });
}

function requestDelete(): void {
    if (props.staff) emit('delete', props.staff);
}
</script>

<template>
    <Dialog v-model:open="dialogOpen">
        <DialogContent
            class="flex max-h-[92vh] min-h-[50vh] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-h-[95vh] sm:min-h-[80vh] sm:max-w-5xl!"
            :show-close-button="false"
        >
            <DialogHeader class="border-b px-4 py-4 text-left sm:px-6">
                <div
                    class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="bg-primary/10 text-primary flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl"
                        >
                            <img
                                v-if="displayAvatarUrl"
                                :src="displayAvatarUrl"
                                :alt="headerSubtitle"
                                class="size-full object-cover"
                            />
                            <UserCircle v-else class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <DialogTitle
                                class="text-lg font-semibold tracking-tight sm:text-xl"
                            >
                                {{ isEditing ? 'Kelola staf' : 'Tambah staf' }}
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
                            {{ isEditing ? 'Simpan' : 'Buat akun' }}
                        </Button>
                    </div>
                </div>
                <DialogDescription class="sr-only">
                    Detail staf, peran dan lokasi, serta pengaturan akun.
                </DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div
                    class="flex flex-col gap-4 px-4 py-4 md:flex-row md:items-start md:gap-6 md:px-6"
                >
                    <nav
                        class="bg-muted flex h-fit w-full shrink-0 gap-1 self-start overflow-x-auto rounded-xl p-1.5 md:sticky md:top-2 md:w-52 md:flex-col"
                        aria-label="Bagian staf"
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
                            <section class="space-y-4">
                                <h2 class="text-xl font-semibold">
                                    Foto profil
                                </h2>
                                <div
                                    class="flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6"
                                >
                                    <div
                                        class="bg-muted relative size-32 shrink-0 overflow-hidden rounded-full border"
                                    >
                                        <img
                                            v-if="displayAvatarUrl"
                                            :src="displayAvatarUrl"
                                            alt="Foto profil"
                                            class="size-full object-cover"
                                        />
                                        <div
                                            v-else
                                            class="text-muted-foreground flex size-full items-center justify-center"
                                        >
                                            <UserCircle class="size-16" />
                                        </div>
                                    </div>
                                    <div class="flex flex-col gap-2">
                                        <div class="flex flex-wrap gap-2">
                                            <Button
                                                as-child
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                            >
                                                <label class="cursor-pointer">
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/png,image/gif,image/webp"
                                                        class="sr-only"
                                                        @change="openAvatarCrop"
                                                    />
                                                    <ImagePlus class="size-4" />
                                                    {{
                                                        displayAvatarUrl
                                                            ? 'Ganti foto'
                                                            : 'Unggah foto'
                                                    }}
                                                </label>
                                            </Button>
                                            <Button
                                                v-if="displayAvatarUrl"
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                class="border-red-200 text-red-600 hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                                                @click="removeAvatar"
                                            >
                                                <Trash2 class="size-4" />
                                                Hapus foto
                                            </Button>
                                        </div>
                                        <InputError
                                            :message="form.errors.avatar"
                                        />
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            Format JPG, PNG, GIF, atau WebP.
                                            Maksimal 2 MB.
                                        </p>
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
                                        <UserCircle class="size-4" />
                                    </span>
                                    Informasi pribadi
                                </h2>
                                <div class="app-form-field">
                                    <Label for="staff-name" required
                                        >Nama Lengkap</Label
                                    >
                                    <Input
                                        id="staff-name"
                                        v-model="form.name"
                                        autocomplete="name"
                                        placeholder="contoh: Siti Rahma"
                                    />
                                    <InputError :message="form.errors.name" />
                                </div>
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="app-form-field">
                                        <Label for="staff-dob"
                                            >Tanggal Lahir</Label
                                        >
                                        <DatePicker
                                            id="staff-dob"
                                            v-model="form.date_of_birth"
                                            :max-date="today"
                                            :teleport-to="false"
                                        />
                                        <InputError
                                            :message="form.errors.date_of_birth"
                                        />
                                    </div>
                                    <div class="app-form-field">
                                        <Label for="staff-gender"
                                            >Jenis Kelamin</Label
                                        >
                                        <CustomSelect
                                            id="staff-gender"
                                            v-model="form.gender"
                                            :options="genderOptions"
                                            placeholder="Pilih jenis kelamin"
                                            :teleport-to="false"
                                        />
                                        <InputError
                                            :message="form.errors.gender"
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
                                        <Contact class="size-4" />
                                    </span>
                                    Informasi kontak
                                </h2>
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="app-form-field">
                                        <Label
                                            for="staff-email"
                                            :required="form.role !== 'cashier'"
                                            >Email</Label
                                        >
                                        <Input
                                            id="staff-email"
                                            v-model="form.email"
                                            type="email"
                                            autocomplete="off"
                                            placeholder="nama@toko.com"
                                        />
                                        <p
                                            class="text-muted-foreground text-xs leading-5"
                                        >
                                            Wajib untuk Admin dan Manager,
                                            dipakai untuk reset password.
                                        </p>
                                        <InputError
                                            :message="form.errors.email"
                                        />
                                    </div>
                                    <div class="app-form-field">
                                        <Label for="staff-phone">Telepon</Label>
                                        <PhoneInput
                                            id="staff-phone"
                                            v-model="phone"
                                            class="w-full"
                                            :countries="phoneCountries"
                                            default-country-code="ID"
                                            placeholder="812 3456 7890"
                                        />
                                        <InputError
                                            :message="form.errors.phone"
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
                                        <MapPin class="size-4" />
                                    </span>
                                    Alamat
                                </h2>
                                <div class="app-form-field">
                                    <Label for="staff-address">Alamat</Label>
                                    <Input
                                        id="staff-address"
                                        v-model="form.address"
                                        autocomplete="street-address"
                                        placeholder="Jl. Melati No. 1"
                                    />
                                    <InputError
                                        :message="form.errors.address"
                                    />
                                </div>
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="app-form-field">
                                        <Label for="staff-city">Kota</Label>
                                        <Input
                                            id="staff-city"
                                            v-model="form.city"
                                            placeholder="Jakarta"
                                        />
                                        <InputError
                                            :message="form.errors.city"
                                        />
                                    </div>
                                    <div class="app-form-field">
                                        <Label for="staff-post-code"
                                            >Kode pos</Label
                                        >
                                        <Input
                                            id="staff-post-code"
                                            v-model="form.post_code"
                                            inputmode="numeric"
                                            placeholder="10110"
                                        />
                                        <InputError
                                            :message="form.errors.post_code"
                                        />
                                    </div>
                                </div>
                            </section>
                        </div>

                        <div
                            v-show="activeTab === 'role-access'"
                            class="space-y-8 pb-4"
                        >
                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <Shield class="size-4" />
                                    </span>
                                    Peran
                                </h2>
                                <div
                                    v-if="!canEditRole"
                                    class="flex items-center gap-3 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3"
                                >
                                    <Shield
                                        class="size-4 shrink-0 text-amber-600"
                                    />
                                    <p class="text-sm text-amber-800">
                                        Anda tidak dapat mengubah peran akun
                                        sendiri.
                                    </p>
                                </div>
                                <div
                                    class="grid gap-3 sm:grid-cols-3"
                                    role="radiogroup"
                                    aria-label="Peran staf"
                                >
                                    <button
                                        v-for="role in roleOrder"
                                        :key="role"
                                        type="button"
                                        role="radio"
                                        :aria-checked="form.role === role"
                                        :disabled="!canEditRole"
                                        class="focus-visible:ring-primary/40 flex flex-col items-start gap-2 rounded-xl border bg-white px-4 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none disabled:cursor-not-allowed"
                                        :class="[
                                            form.role === role
                                                ? 'border-primary bg-primary/5'
                                                : 'border-border',
                                            canEditRole
                                                ? 'hover:border-primary/40 cursor-pointer'
                                                : 'opacity-60',
                                        ]"
                                        @click="selectRole(role)"
                                    >
                                        <span
                                            class="flex w-full items-center justify-between gap-2"
                                        >
                                            <span
                                                class="text-sm font-semibold"
                                                >{{ roleLabels[role] }}</span
                                            >
                                            <span
                                                class="flex size-5 shrink-0 items-center justify-center rounded-full border"
                                                :class="
                                                    form.role === role
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border'
                                                "
                                            >
                                                <Check
                                                    v-if="form.role === role"
                                                    class="size-3"
                                                />
                                            </span>
                                        </span>
                                        <span
                                            class="text-muted-foreground text-xs leading-5"
                                        >
                                            {{
                                                roleSummaries[role].join(' · ')
                                            }}
                                        </span>
                                    </button>
                                </div>
                                <InputError :message="form.errors.role" />
                            </section>

                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <MapPin class="size-4" />
                                    </span>
                                    Penempatan lokasi
                                </h2>

                                <div
                                    v-if="form.role === 'admin'"
                                    class="border-primary/20 bg-primary/5 flex items-center gap-3 rounded-xl border px-4 py-3"
                                >
                                    <MapPin
                                        class="text-primary size-4 shrink-0"
                                    />
                                    <p class="text-sm">
                                        Admin memiliki akses ke semua lokasi,
                                        termasuk lokasi yang ditambahkan nanti.
                                    </p>
                                </div>

                                <div
                                    v-else-if="locations.length === 0"
                                    class="text-muted-foreground rounded-xl border border-dashed px-4 py-3 text-sm"
                                >
                                    Belum ada lokasi aktif. Tambahkan lokasi di
                                    Pengaturan bisnis terlebih dahulu.
                                </div>

                                <div v-else class="app-form-field">
                                    <Label required>
                                        {{
                                            form.role === 'cashier'
                                                ? 'Lokasi tugas'
                                                : 'Lokasi yang dikelola'
                                        }}
                                    </Label>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label
                                            v-for="location in locations"
                                            :key="location.id"
                                            class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white p-3 transition-colors"
                                            :class="
                                                form.location_ids.includes(
                                                    location.id,
                                                )
                                                    ? 'border-primary bg-primary/5'
                                                    : 'hover:border-primary/40'
                                            "
                                        >
                                            <Checkbox
                                                class="mt-0.5"
                                                :model-value="
                                                    form.location_ids.includes(
                                                        location.id,
                                                    )
                                                "
                                                @update:model-value="
                                                    (value) =>
                                                        toggleLocation(
                                                            location.id,
                                                            value,
                                                        )
                                                "
                                            />
                                            <span class="min-w-0 flex-1">
                                                <span
                                                    class="flex items-center gap-1.5"
                                                >
                                                    <span
                                                        class="truncate text-sm font-medium"
                                                        >{{
                                                            location.name
                                                        }}</span
                                                    >
                                                    <span
                                                        class="bg-muted text-muted-foreground shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold"
                                                        >{{
                                                            location.code
                                                        }}</span
                                                    >
                                                </span>
                                                <span
                                                    class="text-muted-foreground mt-0.5 block truncate text-xs"
                                                >
                                                    {{ location.address_line }}
                                                </span>
                                            </span>
                                        </label>
                                    </div>
                                    <p
                                        class="text-muted-foreground text-xs leading-5"
                                    >
                                        {{
                                            form.role === 'cashier'
                                                ? 'Kasir hanya dapat ditempatkan di satu lokasi. Memilih lokasi lain akan mengganti pilihan sebelumnya.'
                                                : 'Manager dapat mengelola lebih dari satu lokasi dan berpindah lokasi aktif dari menu samping.'
                                        }}
                                    </p>
                                    <InputError :message="locationError()" />
                                </div>
                            </section>
                        </div>

                        <div
                            v-show="activeTab === 'financial'"
                            class="space-y-5 pb-4"
                        >
                            <h2
                                class="flex items-center gap-2 text-xl font-semibold"
                            >
                                <span
                                    class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                >
                                    <Wallet class="size-4" />
                                </span>
                                Keuangan & Komisi
                            </h2>
                            <div
                                class="bg-muted/30 flex flex-col items-center justify-center rounded-2xl border border-dashed px-6 py-16 text-center"
                            >
                                <Wallet
                                    class="text-muted-foreground/60 size-10"
                                />
                                <p class="mt-3 text-base font-semibold">
                                    Segera hadir
                                </p>
                                <p
                                    class="text-muted-foreground mt-1 max-w-sm text-sm"
                                >
                                    Atur gaji, komisi penjualan, dan target staf
                                    di sini.
                                </p>
                            </div>
                        </div>

                        <div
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
                                        <Settings class="size-4" />
                                    </span>
                                    Status akun
                                </h2>
                                <div
                                    class="flex items-center justify-between gap-4 rounded-2xl border bg-white px-5 py-4"
                                >
                                    <div class="flex items-center">
                                        <div>
                                            <Label for="staff-active"
                                                >Akun aktif</Label
                                            >
                                            <p
                                                class="text-muted-foreground text-xs"
                                            >
                                                {{
                                                    form.is_active
                                                        ? 'Staf dapat masuk dan bekerja sesuai perannya.'
                                                        : 'Staf tidak dapat masuk. Sesi yang berjalan langsung ditutup.'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <Switch
                                        id="staff-active"
                                        v-model="form.is_active"
                                        :disabled="!canEditRole"
                                    />
                                </div>
                                <InputError :message="form.errors.is_active" />
                            </section>

                            <section class="space-y-5">
                                <h2
                                    class="flex items-center gap-2 text-xl font-semibold"
                                >
                                    <span
                                        class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg"
                                    >
                                        <LogIn class="size-4" />
                                    </span>
                                    Login
                                </h2>
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="app-form-field">
                                        <Label for="staff-username" required
                                            >Username</Label
                                        >
                                        <Input
                                            id="staff-username"
                                            v-model="form.username"
                                            autocomplete="off"
                                            placeholder="contoh: Kasir01"
                                        />
                                        <p
                                            class="text-muted-foreground text-xs leading-5"
                                        >
                                            Dipakai untuk masuk. Huruf dan angka
                                            saja, tanpa spasi.
                                        </p>
                                        <InputError
                                            :message="form.errors.username"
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
                                        <KeyRound class="size-4" />
                                    </span>
                                    Password
                                </h2>
                                <p class="text-muted-foreground -mt-2 text-sm">
                                    {{
                                        isEditing
                                            ? 'Kosongkan bila tidak ingin mengubah kata sandi. Mengubah kata sandi kasir akan menutup sesi POS yang sedang berjalan.'
                                            : 'Berikan kata sandi awal ini kepada staf. Staf dapat menggantinya setelah masuk.'
                                    }}
                                </p>
                                <div
                                    class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                >
                                    <div class="app-form-field">
                                        <Label
                                            for="staff-password"
                                            :required="!isEditing"
                                        >
                                            {{
                                                isEditing
                                                    ? 'Password Baru'
                                                    : 'Password'
                                            }}
                                        </Label>
                                        <PasswordInput
                                            id="staff-password"
                                            v-model="form.password"
                                            autocomplete="new-password"
                                            placeholder="Minimal 8 karakter"
                                        />
                                        <InputError
                                            :message="form.errors.password"
                                        />
                                    </div>
                                    <div class="app-form-field">
                                        <Label
                                            for="staff-password-confirmation"
                                            :required="!isEditing"
                                        >
                                            Ulangi Password
                                        </Label>
                                        <PasswordInput
                                            id="staff-password-confirmation"
                                            v-model="form.password_confirmation"
                                            autocomplete="new-password"
                                            placeholder="Ulangi kata sandi"
                                        />
                                    </div>
                                </div>
                            </section>

                            <section
                                v-if="staff && !staff.is_current_user"
                                class="space-y-4"
                            >
                                <div
                                    class="flex flex-col gap-4 rounded-2xl border border-red-200 bg-red-50/40 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div>
                                        <p
                                            class="text-sm font-semibold text-red-700"
                                        >
                                            Hapus akun
                                        </p>
                                        <p
                                            class="text-muted-foreground mt-0.5 text-xs"
                                        >
                                            Staf tidak dapat masuk lagi. Riwayat
                                            transaksi, Shift, dan aktivitasnya
                                            tetap disimpan.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="shrink-0 border-red-200 text-red-600 hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                                        @click="requestDelete"
                                    >
                                        <Trash2 class="size-4" />
                                        Hapus akun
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
                    {{ isEditing ? 'Simpan' : 'Buat akun' }}
                </Button>
            </div>
        </DialogContent>
    </Dialog>

    <PhotoCropperModal
        :open="avatarCropOpen"
        :image-src="avatarCropSrc"
        :original-file-name="avatarCropFileName"
        :aspect-ratio="1"
        @crop="onAvatarCropped"
        @update:open="
            (value: boolean) => {
                avatarCropOpen = value;
                if (!value) closeAvatarCrop();
            }
        "
    />
</template>
