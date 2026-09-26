<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Archive,
    ChevronLeft,
    ChevronRight,
    KeyRound,
    Pencil,
    Search,
    UserPlus,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/CustomSelect.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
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
import { confirmDialog } from '@/composables/useConfirmDialog';
import { notifySuccess } from '@/lib/notify';

type Role = 'cashier' | 'manager' | 'admin';
type Staff = {
    id: number;
    name: string;
    username: string;
    email: string | null;
    role: Role;
    role_label: string;
    location_id: number | null;
    location_name: string | null;
    is_active: boolean;
    has_open_shift: boolean;
    joined_at: string | null;
    is_current_user: boolean;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const roleOptions = [
    { value: 'cashier', label: 'Kasir' },
    { value: 'manager', label: 'Manager' },
    { value: 'admin', label: 'Admin' },
];
const roleFilterOptions = [
    { value: 'all', label: 'Semua peran' },
    ...roleOptions,
];
const statusFilterOptions = [
    { value: 'all', label: 'Semua status' },
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
];

const props = defineProps<{
    staff: {
        data: Staff[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search?: string;
        role?: string;
        status?: string;
    };
    roleSummaries: Record<Role, string[]>;
    locations: Array<{ id: number; name: string; code: string }>;
}>();
const locationOptions = [
    { value: '', label: 'Semua lokasi (Admin)' },
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: `${location.name} · ${location.code}`,
    })),
];
const filters = reactive({
    search: props.filters.search ?? '',
    role: props.filters.role ?? 'all',
    status: props.filters.status ?? 'all',
});
const createOpen = ref(false);
const editOpen = ref(false);
const passwordOpen = ref(false);
const selectedStaff = ref<Staff | null>(null);
const createForm = useForm({
    name: '',
    username: '',
    email: '',
    role: 'cashier' as Role,
    location_id: props.locations[0]?.id ? String(props.locations[0].id) : '',
    password: '',
    password_confirmation: '',
});
const editForm = useForm({
    name: '',
    username: '',
    email: '',
    role: 'cashier' as Role,
    location_id: '',
    is_active: true,
});
const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

defineOptions({
    layout: { breadcrumbs: [{ title: 'Akses pengguna', href: '/team' }] },
});

function roleBand(role: Role): string {
    return props.roleSummaries[role].join(' · ');
}

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}

function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}

function applyFilters(): void {
    router.get(
        '/team',
        {
            search: filters.search || undefined,
            role: filters.role === 'all' ? undefined : filters.role,
            status: filters.status === 'all' ? undefined : filters.status,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    filters.search = '';
    filters.role = 'all';
    filters.status = 'all';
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
    createForm.post('/team', {
        preserveScroll: true,
        onSuccess: () => {
            createOpen.value = false;
            createForm.reset();
        },
    });
}

function openEdit(staff: Staff): void {
    selectedStaff.value = staff;
    editForm.name = staff.name;
    editForm.username = staff.username;
    editForm.email = staff.email ?? '';
    editForm.role = staff.role;
    editForm.location_id = staff.location_id ? String(staff.location_id) : '';
    editForm.is_active = staff.is_active;
    editForm.clearErrors();
    editOpen.value = true;
}

function updateCreateRole(role: string): void {
    createForm.role = role as Role;
}

function updateEditRole(role: string): void {
    editForm.role = role as Role;
}

function submitEdit(): void {
    if (!selectedStaff.value) return;
    editForm.put(`/team/${selectedStaff.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editOpen.value = false;
        },
    });
}

function openPassword(staff: Staff): void {
    selectedStaff.value = staff;
    passwordForm.reset();
    passwordForm.clearErrors();
    passwordOpen.value = true;
}

function submitPassword(): void {
    if (!selectedStaff.value) return;
    passwordForm.put(`/team/${selectedStaff.value.id}/password`, {
        preserveScroll: true,
        onSuccess: () => {
            passwordOpen.value = false;
            passwordForm.reset();
            notifySuccess('Kata sandi staf berhasil diubah.');
        },
    });
}

async function archiveStaff(staff: Staff): Promise<void> {
    const confirmed = await confirmDialog({
        title: `Arsipkan akun ${staff.name}?`,
        description:
            'Akun tidak dapat masuk lagi. Riwayat transaksi, shift, dan aktivitasnya tetap disimpan.',
        warning: staff.has_open_shift
            ? 'Shift staf ini masih berjalan dan harus ditutup terlebih dahulu.'
            : undefined,
        confirmLabel: 'Arsipkan akun',
        cancelLabel: 'Kembali',
        variant: 'destructive',
        confirmDisabled: staff.has_open_shift,
    });
    if (!confirmed) {
        return;
    }

    router.delete(`/team/${staff.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            notifySuccess('Akun staf berhasil diarsipkan.');
        },
        onError: (errors) =>
            toast.error(
                String(
                    errors.user ??
                        errors.is_active ??
                        'Akun belum dapat diarsipkan.',
                ),
            ),
    });
}
</script>

<template>
    <Head title="Akses pengguna" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Akses pengguna</h1>
                <p class="text-muted-foreground mt-2">
                    Cari staf, ubah peran, atau nonaktifkan akun.
                </p>
            </div>
            <Button @click="openCreate"
                ><UserPlus class="size-4" />Tambah staf</Button
            >
        </header>

        <section class="app-card p-5">
            <form
                class="grid gap-4 md:grid-cols-[minmax(220px,1fr)_160px_160px_auto] md:items-end"
                @submit.prevent="applyFilters"
            >
                <div class="app-form-field">
                    <Label for="staff-search">Cari</Label>
                    <div class="relative">
                        <Search
                            class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                        /><Input
                            id="staff-search"
                            v-model="filters.search"
                            class="pl-10"
                            placeholder="Nama, username, atau email"
                        />
                    </div>
                </div>
                <div class="app-form-field">
                    <Label for="role-filter">Peran</Label>
                    <CustomSelect
                        id="role-filter"
                        v-model="filters.role"
                        :options="roleFilterOptions"
                    />
                </div>
                <div class="app-form-field">
                    <Label for="status-filter">Status</Label>
                    <CustomSelect
                        id="status-filter"
                        v-model="filters.status"
                        :options="statusFilterOptions"
                    />
                </div>
                <div class="app-filter-actions">
                    <Button type="submit" size="field">Cari</Button
                    ><Button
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
            <div class="app-card-header">
                <h2 class="font-semibold">Staf</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    {{ staff.total }} akun
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Nama</th>
                            <th class="px-5 py-3 text-left">Username</th>
                            <th class="px-5 py-3 text-left">Peran</th>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-left">Status</th>
                            <th class="px-5 py-3 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="person in staff.data"
                            :key="person.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <p class="font-semibold">
                                    {{ person.name }}
                                    <span
                                        v-if="person.is_current_user"
                                        class="text-muted-foreground font-normal"
                                        >(Anda)</span
                                    >
                                </p>
                                <p
                                    v-if="person.email"
                                    class="text-muted-foreground mt-0.5 text-xs"
                                >
                                    {{ person.email }}
                                </p>
                            </td>
                            <td class="px-5 py-4 font-medium">
                                {{ person.username }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="border-primary/20 bg-primary/5 text-primary rounded-full border px-2.5 py-1 text-xs font-semibold"
                                    >{{ person.role_label }}</span
                                >
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                {{ person.location_name || 'Semua lokasi' }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center gap-2 font-medium"
                                    :class="
                                        person.is_active
                                            ? 'text-emerald-700 dark:text-emerald-300'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :class="
                                            person.is_active
                                                ? 'bg-emerald-500'
                                                : 'bg-slate-400'
                                        "
                                    />{{
                                        person.is_active ? 'Aktif' : 'Nonaktif'
                                    }}
                                </span>
                                <p
                                    v-if="person.has_open_shift"
                                    class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300"
                                >
                                    Shift berjalan
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Ubah ${person.name}`"
                                        @click="openEdit(person)"
                                        ><Pencil class="size-4"
                                    /></Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Ubah kata sandi ${person.name}`"
                                        @click="openPassword(person)"
                                        ><KeyRound class="size-4"
                                    /></Button>
                                    <Button
                                        v-if="!person.is_current_user"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Arsipkan ${person.name}`"
                                        @click="archiveStaff(person)"
                                        ><Archive class="size-4"
                                    /></Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!staff.data.length">
                            <td colspan="6" class="px-5 py-16 text-center">
                                <p class="font-semibold">
                                    Staf tidak ditemukan
                                </p>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Ubah pencarian atau tambah staf baru.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="staff.links.length > 3"
                class="flex items-center justify-between border-t px-5 py-4"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ staff.from }}–{{ staff.to }} dari
                    {{ staff.total }}
                </p>
                <div class="flex gap-1">
                    <Button
                        v-for="link in staff.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                        :class="link.active && 'border-primary text-primary'"
                        ><Link v-if="link.url" :href="link.url" preserve-scroll
                            ><ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4" /><ChevronRight
                                v-else-if="isNextLink(link.label)"
                                class="size-4" /><span
                                v-else
                                v-html="link.label" /></Link
                        ><span v-else
                            ><ChevronLeft
                                v-if="isPrevLink(link.label)"
                                class="size-4" /><ChevronRight
                                v-else
                                class="size-4" /></span
                    ></Button>
                </div>
            </div>
        </section>

        <Dialog v-model:open="createOpen">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle>Tambah staf</DialogTitle
                    ><DialogDescription
                        >Akun langsung aktif. Email tidak wajib karena masuk
                        memakai username.</DialogDescription
                    ></DialogHeader
                >
                <form class="app-form-stack" @submit.prevent="submitCreate">
                    <div class="app-form-field">
                        <Label for="staff-name" required>Nama</Label
                        ><Input
                            id="staff-name"
                            v-model="createForm.name"
                            autocomplete="name"
                            required
                        /><InputError :message="createForm.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="staff-username" required>Username</Label
                        ><Input
                            id="staff-username"
                            v-model="createForm.username"
                            autocomplete="username"
                            placeholder="contoh: Kasir01"
                            required
                        />
                        <p class="text-muted-foreground text-xs leading-5">
                            Gunakan huruf dan angka saja, tanpa spasi atau
                            simbol.
                        </p>
                        <InputError :message="createForm.errors.username" />
                    </div>
                    <div class="app-form-field">
                        <Label
                            for="staff-email"
                            :required="createForm.role !== 'cashier'"
                            >Email</Label
                        ><Input
                            id="staff-email"
                            v-model="createForm.email"
                            type="email"
                            autocomplete="email"
                        />
                        <p class="text-muted-foreground text-xs leading-5">
                            Wajib untuk Admin dan Manager; dipakai untuk login
                            dan reset kata sandi.
                        </p>
                        <InputError :message="createForm.errors.email" />
                    </div>
                    <div class="app-form-field">
                        <Label for="staff-role" required>Peran</Label>
                        <CustomSelect
                            id="staff-role"
                            :model-value="createForm.role"
                            :options="roleOptions"
                            @update:model-value="updateCreateRole"
                        />
                        <p class="text-muted-foreground text-xs leading-5">
                            {{ roleBand(createForm.role) }}
                        </p>
                        <InputError :message="createForm.errors.role" />
                    </div>
                    <div class="app-form-field">
                        <Label
                            for="staff-location"
                            :required="createForm.role !== 'admin'"
                            >Lokasi</Label
                        >
                        <CustomSelect
                            id="staff-location"
                            v-model="createForm.location_id"
                            :options="locationOptions"
                        />
                        <InputError :message="createForm.errors.location_id" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="app-form-field">
                            <Label for="staff-password" required
                                >Kata sandi awal</Label
                            >
                            <Input
                                id="staff-password"
                                v-model="createForm.password"
                                type="password"
                                autocomplete="new-password"
                                required
                            /><InputError
                                :message="createForm.errors.password"
                            />
                        </div>
                        <div class="app-form-field">
                            <Label for="staff-password-confirmation" required
                                >Ulangi kata sandi</Label
                            >
                            <Input
                                id="staff-password-confirmation"
                                v-model="createForm.password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                required
                            />
                        </div>
                    </div>
                    <DialogFooter
                        ><Button
                            type="button"
                            variant="outline"
                            @click="createOpen = false"
                            >Batal</Button
                        ><Button type="submit" :disabled="createForm.processing"
                            ><UserPlus class="size-4" />Buat akun</Button
                        ></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="editOpen">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle>Ubah akses staf</DialogTitle
                    ><DialogDescription
                        >Perubahan berlaku pada permintaan berikutnya dari akun
                        ini.</DialogDescription
                    ></DialogHeader
                >
                <form class="app-form-stack" @submit.prevent="submitEdit">
                    <div class="app-form-field">
                        <Label for="edit-staff-name" required>Nama</Label
                        ><Input
                            id="edit-staff-name"
                            v-model="editForm.name"
                            required
                        /><InputError :message="editForm.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="edit-staff-username" required
                            >Username</Label
                        >
                        <Input
                            id="edit-staff-username"
                            v-model="editForm.username"
                            autocomplete="username"
                            required
                        />
                        <p class="text-muted-foreground text-xs leading-5">
                            Gunakan huruf dan angka saja, tanpa spasi atau
                            simbol.
                        </p>
                        <InputError :message="editForm.errors.username" />
                    </div>
                    <div class="app-form-field">
                        <Label
                            for="edit-staff-email"
                            :required="editForm.role !== 'cashier'"
                            >Email</Label
                        ><Input
                            id="edit-staff-email"
                            v-model="editForm.email"
                            type="email"
                        /><InputError :message="editForm.errors.email" />
                    </div>
                    <div class="app-form-field">
                        <Label for="edit-staff-role" required>Peran</Label>
                        <CustomSelect
                            id="edit-staff-role"
                            :model-value="editForm.role"
                            :options="roleOptions"
                            :disabled="selectedStaff?.is_current_user"
                            @update:model-value="updateEditRole"
                        />
                        <p class="text-muted-foreground text-xs leading-5">
                            {{ roleBand(editForm.role) }}
                        </p>
                        <InputError :message="editForm.errors.role" />
                    </div>
                    <div class="app-form-field">
                        <Label
                            for="edit-staff-location"
                            :required="editForm.role !== 'admin'"
                            >Lokasi</Label
                        >
                        <CustomSelect
                            id="edit-staff-location"
                            v-model="editForm.location_id"
                            :options="locationOptions"
                        />
                        <InputError :message="editForm.errors.location_id" />
                    </div>
                    <label
                        class="flex items-start gap-3 rounded-lg border p-4"
                        :class="selectedStaff?.is_current_user && 'opacity-60'"
                    >
                        <Checkbox
                            v-model="editForm.is_active"
                            :disabled="selectedStaff?.is_current_user"
                        />
                        <span
                            ><span class="block text-sm font-semibold"
                                >Akun aktif</span
                            ><span
                                class="text-muted-foreground mt-1 block text-xs"
                                >Akun nonaktif langsung kehilangan akses
                                masuk.</span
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
                            ><Pencil class="size-4" />Simpan akses</Button
                        ></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="passwordOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Ubah kata sandi</DialogTitle>
                    <DialogDescription>
                        Tetapkan kata sandi baru untuk
                        {{ selectedStaff?.name ?? 'staf ini' }}. Beritahu staf
                        agar mengganti lagi setelah masuk bila perlu.
                    </DialogDescription>
                </DialogHeader>
                <form class="app-form-stack" @submit.prevent="submitPassword">
                    <div class="app-form-field">
                        <Label for="staff-new-password" required
                            >Kata sandi baru</Label
                        >
                        <PasswordInput
                            id="staff-new-password"
                            v-model="passwordForm.password"
                            autocomplete="new-password"
                            placeholder="Kata sandi baru"
                            required
                        />
                        <InputError :message="passwordForm.errors.password" />
                    </div>
                    <div class="app-form-field">
                        <Label for="staff-new-password-confirmation" required
                            >Ulangi kata sandi</Label
                        >
                        <PasswordInput
                            id="staff-new-password-confirmation"
                            v-model="passwordForm.password_confirmation"
                            autocomplete="new-password"
                            placeholder="Ulangi kata sandi"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="passwordOpen = false"
                            >Batal</Button
                        >
                        <Button
                            type="submit"
                            :disabled="passwordForm.processing"
                            ><KeyRound class="size-4" />Simpan kata
                            sandi</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
