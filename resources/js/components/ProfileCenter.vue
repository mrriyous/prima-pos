<script setup lang="ts">
import { Form, Link, router, usePage } from '@inertiajs/vue3';
import {
    Camera,
    ChevronRight,
    LockKeyhole,
    Mail,
    MapPin,
    Pencil,
    Phone,
    ShieldCheck,
    Trash2,
    UserRound,
} from '@lucide/vue';
import { computed, ref, useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import PhotoCropperModal from '@/components/PhotoCropperModal.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useInitials } from '@/composables/useInitials';
import { edit as editSecurity } from '@/routes/security';
import { send } from '@/routes/verification';
import type { User } from '@/types/auth';

const page = usePage();
const user = computed(() => page.props.auth.user as User);
const { getInitials } = useInitials();
const avatarInput = useTemplateRef<HTMLInputElement>('avatarInput');
const cropOpen = ref(false);
const cropSource = ref('');
const cropFileName = ref('');
const avatarProcessing = ref(false);

const profileItems = [
    {
        title: 'Keamanan akun',
        description: 'Kata sandi, autentikasi dua faktor, dan sesi masuk.',
        icon: LockKeyhole,
        href: editSecurity(),
    },
];

function chooseAvatar() {
    avatarInput.value?.click();
}
function openCrop(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    if (cropSource.value) URL.revokeObjectURL(cropSource.value);
    cropSource.value = URL.createObjectURL(file);
    cropFileName.value = file.name;
    cropOpen.value = true;
    input.value = '';
}
function closeCrop() {
    cropOpen.value = false;
    if (cropSource.value) URL.revokeObjectURL(cropSource.value);
    cropSource.value = '';
    cropFileName.value = '';
}
function uploadAvatar(file: File) {
    const data = new FormData();
    data.append('avatar', file);
    avatarProcessing.value = true;
    router.post('/settings/profile/avatar', data, {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            avatarProcessing.value = false;
            closeCrop();
        },
    });
}
function deleteAvatar() {
    avatarProcessing.value = true;
    router.delete('/settings/profile/avatar', {
        preserveScroll: true,
        onFinish: () => {
            avatarProcessing.value = false;
        },
    });
}
</script>

<template>
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">Profil saya</h1>
            <p class="text-muted-foreground">
                Kelola identitas staf dan preferensi akun Anda.
            </p>
        </header>

        <div
            class="grid min-w-0 gap-6 lg:grid-cols-[280px_minmax(0,1fr)] lg:items-start lg:gap-8"
        >
            <aside
                class="app-card relative overflow-hidden p-5 text-center sm:p-7 lg:sticky lg:top-24"
            >
                <div
                    class="bg-primary/8 pointer-events-none absolute -top-12 -right-12 size-40 rounded-full blur-3xl"
                />
                <input
                    ref="avatarInput"
                    type="file"
                    accept="image/jpeg,image/png,image/gif,image/webp"
                    class="sr-only"
                    @change="openCrop"
                />
                <div class="relative mx-auto w-fit">
                    <div
                        class="ring-primary/20 bg-primary relative flex size-28 items-center justify-center overflow-hidden rounded-full border-4 border-white text-2xl font-semibold text-white shadow-lg ring-2 ring-offset-2 ring-offset-white sm:size-32 dark:border-slate-900 dark:ring-offset-slate-950"
                    >
                        <img
                            v-if="user.avatar_url"
                            :src="user.avatar_url"
                            :alt="user.name"
                            class="size-full object-cover"
                        />
                        <span v-else>{{ getInitials(user.name) }}</span>
                        <div
                            v-if="avatarProcessing"
                            class="absolute inset-0 grid place-items-center bg-slate-950/55 text-xs font-semibold"
                        >
                            Memproses…
                        </div>
                    </div>
                    <button
                        type="button"
                        class="bg-primary focus-visible:ring-primary absolute -right-1 -bottom-1 grid size-10 place-items-center rounded-full border-2 border-white text-white shadow-lg transition hover:bg-emerald-700 focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none dark:border-slate-900"
                        :disabled="avatarProcessing"
                        aria-label="Ubah foto profil"
                        @click="chooseAvatar"
                    >
                        <Pencil class="size-4" />
                    </button>
                </div>
                <h2
                    class="mt-6 truncate text-lg font-semibold"
                    :title="user.name"
                >
                    {{ user.name }}
                </h2>
                <p
                    class="text-muted-foreground mt-1 truncate text-sm"
                    :title="user.email || user.username"
                >
                    {{ user.email || '@' + user.username }}
                </p>
                <span
                    class="bg-accent text-accent-foreground mt-4 inline-flex rounded-full px-3 py-1.5 text-xs font-semibold"
                    >Staf retail</span
                >
                <div class="mt-6 flex flex-col gap-2">
                    <Button
                        variant="outline"
                        class="w-full"
                        :disabled="avatarProcessing"
                        @click="chooseAvatar"
                        ><Camera class="size-4" />{{
                            user.avatar_url ? 'Ganti foto' : 'Unggah foto'
                        }}</Button
                    >
                    <Button
                        v-if="user.avatar_url"
                        variant="ghost"
                        class="text-destructive hover:text-destructive w-full"
                        :disabled="avatarProcessing"
                        @click="deleteAvatar"
                        ><Trash2 class="size-4" />Hapus foto</Button
                    >
                </div>
                <p class="text-muted-foreground mt-4 text-xs leading-5">
                    JPG, PNG, GIF, atau WebP. Maksimal 12 MB.
                </p>
            </aside>

            <div class="min-w-0 space-y-6">
                <section class="app-card overflow-hidden">
                    <div class="app-card-header flex items-center gap-3">
                        <span
                            class="bg-accent text-primary grid size-10 place-items-center rounded-lg"
                            ><UserRound class="size-5"
                        /></span>
                        <div>
                            <h2 class="font-semibold">Informasi pribadi</h2>
                            <p class="text-muted-foreground text-sm">
                                Data untuk mengenali staf di dalam POS.
                            </p>
                        </div>
                    </div>
                    <Form
                        v-bind="ProfileController.update.form()"
                        class="app-card-body app-form-stack"
                        v-slot="{ errors, processing, recentlySuccessful }"
                        :options="{ preserveScroll: true }"
                    >
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div class="app-form-field sm:col-span-2">
                                <Label for="name" required>Nama lengkap</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    :default-value="user.name"
                                    required
                                    autocomplete="name"
                                    placeholder="Nama lengkap staf"
                                /><InputError :message="errors.name" />
                            </div>
                            <div class="app-form-field">
                                <Label for="email"
                                    ><Mail class="mr-1 inline size-4" />Alamat
                                    email</Label
                                ><Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    :default-value="user.email ?? ''"
                                    autocomplete="email"
                                    placeholder="Opsional"
                                /><InputError :message="errors.email" />
                            </div>
                            <div class="app-form-field">
                                <Label for="phone"
                                    ><Phone class="mr-1 inline size-4" />Nomor
                                    telepon</Label
                                ><Input
                                    id="phone"
                                    name="phone"
                                    type="tel"
                                    :default-value="user.phone ?? ''"
                                    autocomplete="tel"
                                    placeholder="Contoh: 0812 3456 7890"
                                /><InputError :message="errors.phone" />
                            </div>
                        </div>
                        <div class="border-t pt-6">
                            <h3 class="flex items-center gap-2 font-semibold">
                                <MapPin class="text-primary size-4" />Alamat
                            </h3>
                            <div class="mt-4 grid gap-5 sm:grid-cols-2">
                                <div class="app-form-field sm:col-span-2">
                                    <Label for="address">Alamat lengkap</Label
                                    ><Textarea
                                        id="address"
                                        name="address"
                                        :model-value="user.address ?? ''"
                                        placeholder="Nama jalan, nomor bangunan, kecamatan"
                                    /><InputError :message="errors.address" />
                                </div>
                                <div class="app-form-field">
                                    <Label for="city">Kota/Kabupaten</Label
                                    ><Input
                                        id="city"
                                        name="city"
                                        :default-value="user.city ?? ''"
                                        placeholder="Kota/Kabupaten"
                                    /><InputError :message="errors.city" />
                                </div>
                                <div class="app-form-field">
                                    <Label for="post_code">Kode pos</Label
                                    ><Input
                                        id="post_code"
                                        name="post_code"
                                        :default-value="user.post_code ?? ''"
                                        inputmode="numeric"
                                        placeholder="Kode pos"
                                    /><InputError :message="errors.post_code" />
                                </div>
                            </div>
                        </div>
                        <div
                            v-if="
                                page.props.mustVerifyEmail &&
                                !user.email_verified_at
                            "
                            class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                        >
                            Email ini belum diverifikasi.
                            <Link
                                :href="send()"
                                as="button"
                                class="font-semibold underline underline-offset-4"
                                >Kirim ulang tautan verifikasi</Link
                            >.
                            <p
                                v-if="
                                    page.props.status ===
                                    'verification-link-sent'
                                "
                                class="mt-2 font-medium"
                            >
                                Tautan baru telah dikirim.
                            </p>
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-3 border-t pt-5"
                        >
                            <Button
                                :disabled="processing"
                                data-test="update-profile-button"
                                >{{
                                    processing
                                        ? 'Menyimpan…'
                                        : 'Simpan perubahan'
                                }}</Button
                            ><span
                                v-if="recentlySuccessful"
                                class="flex items-center gap-1.5 text-sm font-medium text-emerald-700"
                                ><ShieldCheck class="size-4" />Perubahan
                                tersimpan</span
                            >
                        </div>
                    </Form>
                </section>

                <section class="app-card overflow-hidden">
                    <Link
                        v-for="(item, index) in profileItems"
                        :key="item.title"
                        :href="item.href"
                        class="hover:bg-accent/60 group flex items-start gap-4 p-5 transition-colors"
                        :class="index && 'border-t'"
                    >
                        <span
                            class="bg-muted text-muted-foreground group-hover:bg-primary/10 group-hover:text-primary grid size-10 shrink-0 place-items-center rounded-lg transition-colors"
                            ><component :is="item.icon" class="size-5"
                        /></span>
                        <span class="min-w-0 flex-1"
                            ><span class="block font-semibold">{{
                                item.title
                            }}</span
                            ><span
                                class="text-muted-foreground mt-1 block text-sm leading-6"
                                >{{ item.description }}</span
                            ></span
                        >
                        <ChevronRight
                            class="text-muted-foreground group-hover:text-primary mt-2 size-5 shrink-0"
                        />
                    </Link>
                </section>

                <section
                    class="app-card border-red-200 p-5 sm:p-6 dark:border-red-900/60"
                >
                    <DeleteUser />
                </section>
            </div>
        </div>
    </main>

    <PhotoCropperModal
        :open="cropOpen"
        :image-src="cropSource"
        :original-file-name="cropFileName"
        @crop="uploadAvatar"
        @update:open="(open) => (open ? (cropOpen = true) : closeCrop())"
    />
</template>
