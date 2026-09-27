<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Pencil, Search, Trash2, UserPlus } from '@lucide/vue';
import { reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/form/CustomSelect.vue';
import type { Country } from '@/components/form/PhoneInput.vue';
import ManageStaffModal, {
    type StaffFormValue,
    type StaffLocationOption,
    type StaffRole,
} from '@/components/modal/Team/ManageStaffModal.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirmDialog } from '@/composables/useConfirmDialog';

type Staff = StaffFormValue & {
    role_label: string;
    initials: string;
    assigned_to_all_locations: boolean;
    location_names: string[];
    status_label: string;
    joined_at: string | null;
};
type LinkItem = { url: string | null; label: string; active: boolean };

const roleFilterOptions = [
    { value: 'all', label: 'Semua peran' },
    { value: 'cashier', label: 'Kasir' },
    { value: 'manager', label: 'Manager' },
    { value: 'admin', label: 'Admin' },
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
    roleSummaries: Record<StaffRole, string[]>;
    locations: StaffLocationOption[];
    phoneCountries: Country[];
}>();
const filters = reactive({
    search: props.filters.search ?? '',
    role: props.filters.role ?? 'all',
    status: props.filters.status ?? 'all',
});
const modalOpen = ref(false);
const selectedStaff = ref<Staff | null>(null);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Akses pengguna', href: '/team' }] },
});

function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}

function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}

function locationSummary(person: Staff): string {
    if (person.assigned_to_all_locations) return 'Semua lokasi';
    return person.location_names.join(', ') || '—';
}

function applyFilters(): void {
    router.get(
        '/team',
        {
            search: filters.search || undefined,
            role: filters.role === 'all' ? undefined : filters.role,
            status: filters.status === 'all' ? undefined : filters.status,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters(): void {
    filters.search = '';
    filters.role = 'all';
    filters.status = 'all';
    applyFilters();
}

function openCreate(): void {
    selectedStaff.value = null;
    modalOpen.value = true;
}

function openEdit(staff: Staff): void {
    selectedStaff.value = staff;
    modalOpen.value = true;
}

async function deleteStaff(staff: StaffFormValue): Promise<void> {
    const confirmed = await confirmDialog({
        title: `Hapus akun ${staff.name}?`,
        description:
            'Akun tidak dapat masuk lagi. Riwayat transaksi, Shift, dan aktivitasnya tetap disimpan.',
        warning: staff.has_open_shift
            ? 'Shift staf ini masih berjalan dan harus ditutup terlebih dahulu.'
            : undefined,
        confirmLabel: 'Hapus akun',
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
            modalOpen.value = false;
        },
        onError: (errors) =>
            toast.error(
                String(
                    errors.user ??
                        errors.is_active ??
                        'Akun belum dapat dihapus.',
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
                    Kelola data staf, peran, lokasi tugas, dan status akun.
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
                                <div class="flex items-center gap-3">
                                    <Avatar class="size-9 shrink-0 overflow-hidden rounded-full">
                                        <AvatarImage
                                            v-if="person.avatar_url"
                                            :src="person.avatar_url"
                                            :alt="person.name"
                                        />
                                        <AvatarFallback
                                            class="bg-primary/10 text-primary text-xs font-semibold"
                                            >{{ person.initials }}</AvatarFallback
                                        >
                                    </Avatar>
                                    <div class="min-w-0">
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
                                    </div>
                                </div>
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
                            <td class="text-muted-foreground max-w-60 px-5 py-4">
                                <span class="line-clamp-2">{{ locationSummary(person) }}</span>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center gap-2 font-medium"
                                    :class="
                                        person.is_active
                                            ? 'text-emerald-700'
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
                                    />{{ person.status_label }}
                                </span>
                                <p
                                    v-if="person.has_open_shift"
                                    class="mt-1 text-xs font-medium text-amber-700"
                                >
                                    Shift berjalan
                                </p>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Kelola ${person.name}`"
                                        @click="openEdit(person)"
                                        ><Pencil class="size-4"
                                    /></Button>
                                    <Button
                                        v-if="!person.is_current_user"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`Hapus ${person.name}`"
                                        @click="deleteStaff(person)"
                                        ><Trash2 class="size-4"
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

        <ManageStaffModal
            v-model:open="modalOpen"
            :staff="selectedStaff"
            :locations="locations"
            :role-summaries="roleSummaries"
            :phone-countries="phoneCountries"
            @delete="deleteStaff"
        />
    </main>
</template>
