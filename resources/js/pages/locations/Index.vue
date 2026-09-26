<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { MapPin, Pencil, Plus, Trash } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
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

type Location = {
    id: number;
    name: string;
    code: string;
    address: string | null;
    phone: string | null;
    users_count: number;
    pos_machines_count: number;
};

defineProps<{ locations: Location[] }>();

const dialogOpen = ref(false);
const selected = ref<Location | null>(null);
const form = useForm({ name: '', code: '', address: '', phone: '' });

defineOptions({
    layout: { breadcrumbs: [{ title: 'Lokasi', href: '/locations' }] },
});

function openCreate(): void {
    selected.value = null;
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(location: Location): void {
    selected.value = location;
    form.name = location.name;
    form.code = location.code;
    form.address = location.address ?? '';
    form.phone = location.phone ?? '';
    form.clearErrors();
    dialogOpen.value = true;
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
            form.reset();
        },
    };
    if (selected.value) form.put(`/locations/${selected.value.id}`, options);
    else form.post('/locations', options);
}

async function archive(location: Location): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Arsipkan lokasi?',
        description: `${location.name} tidak akan tersedia untuk staf atau Mesin POS baru.`,
        confirmLabel: 'Arsipkan',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;
    router.delete(`/locations/${location.id}`, {
        preserveScroll: true,
        onError: (errors) =>
            toast.error(
                String(errors.location ?? 'Lokasi belum dapat diarsipkan.'),
            ),
    });
}
</script>

<template>
    <Head title="Lokasi" />
    <main class="app-page">
        <header
            class="app-page-header sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1 class="app-page-title">Lokasi bisnis</h1>
                <p class="text-muted-foreground mt-2">
                    Kelola cabang, staf, dan Mesin POS dalam satu bisnis.
                </p>
            </div>
            <Button @click="openCreate"
                ><Plus class="size-4" />Tambah lokasi</Button
            >
        </header>

        <section class="app-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-5 py-3 text-left">Lokasi</th>
                            <th class="px-5 py-3 text-left">Kontak</th>
                            <th class="px-5 py-3 text-left">Penggunaan</th>
                            <th class="px-5 py-3 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="location in locations"
                            :key="location.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4">
                                <div class="flex items-start gap-3">
                                    <MapPin
                                        class="text-primary mt-0.5 size-4"
                                    />
                                    <div>
                                        <p class="font-semibold">
                                            {{ location.name }}
                                        </p>
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ location.code
                                            }}<span v-if="location.address">
                                                · {{ location.address }}</span
                                            >
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                {{ location.phone || '—' }}
                            </td>
                            <td class="px-5 py-4">
                                {{ location.users_count }} staf ·
                                {{ location.pos_machines_count }} mesin
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        @click="openEdit(location)"
                                        ><Pencil class="size-4" />Ubah</Button
                                    ><Button
                                        variant="outline"
                                        size="sm"
                                        class="border-destructive text-destructive"
                                        @click="archive(location)"
                                        ><Trash
                                            class="size-4"
                                        />Arsipkan</Button
                                    >
                                </div>
                            </td>
                        </tr>
                        <tr v-if="locations.length === 0">
                            <td
                                colspan="4"
                                class="text-muted-foreground px-5 py-10 text-center"
                            >
                                Belum ada lokasi.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle>{{
                        selected ? 'Ubah lokasi' : 'Tambah lokasi'
                    }}</DialogTitle
                    ><DialogDescription
                        >Identitas ini ikut tersinkron ke perangkat POS pada
                        lokasi tersebut.</DialogDescription
                    ></DialogHeader
                >
                <form class="app-form-stack" @submit.prevent="submit">
                    <div class="app-form-field">
                        <Label for="location-name" required>Nama lokasi</Label
                        ><Input
                            id="location-name"
                            v-model="form.name"
                        /><InputError :message="form.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="location-code" required>Kode lokasi</Label
                        ><Input
                            id="location-code"
                            v-model="form.code"
                            placeholder="UTAMA"
                        /><InputError :message="form.errors.code" />
                    </div>
                    <div class="app-form-field">
                        <Label for="location-address">Alamat</Label
                        ><Input
                            id="location-address"
                            v-model="form.address"
                        /><InputError :message="form.errors.address" />
                    </div>
                    <div class="app-form-field">
                        <Label for="location-phone">Telepon</Label
                        ><Input
                            id="location-phone"
                            v-model="form.phone"
                        /><InputError :message="form.errors.phone" />
                    </div>
                    <DialogFooter
                        ><Button
                            type="button"
                            variant="outline"
                            @click="dialogOpen = false"
                            >Batal</Button
                        ><Button type="submit" :disabled="form.processing">{{
                            form.processing ? 'Menyimpan…' : 'Simpan'
                        }}</Button></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
