<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type BusinessSettings = {
    name: string;
    address: string | null;
    phone: string | null;
    location_code: string;
    receipt_footer: string | null;
};

const props = defineProps<{
    business: BusinessSettings;
}>();

const form = useForm({
    name: props.business.name,
    address: props.business.address ?? '',
    phone: props.business.phone ?? '',
    location_code: props.business.location_code,
});

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengaturan bisnis', href: '/settings/business' }],
    },
});

function submit(): void {
    form.patch('/settings/business', {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Pengaturan bisnis" />

    <h1 class="sr-only">Pengaturan bisnis</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Identitas toko"
            description="Nama, alamat, dan kode lokasi dipakai di struk, kasir, serta ringkasan toko."
        />

        <form class="app-form-stack" @submit.prevent="submit">
            <div class="app-form-field">
                <Label for="business-name" required>Nama bisnis</Label>
                <Input
                    id="business-name"
                    v-model="form.name"
                    placeholder="contoh: Toko Prima"
                    autocomplete="organization"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="app-form-field">
                <Label for="business-address">Alamat</Label>
                <Textarea
                    id="business-address"
                    v-model="form.address"
                    rows="3"
                    placeholder="Alamat toko yang tampil di struk"
                />
                <InputError :message="form.errors.address" />
            </div>

            <div class="app-form-field">
                <Label for="business-phone">Telepon</Label>
                <Input
                    id="business-phone"
                    v-model="form.phone"
                    placeholder="contoh: 0812-3456-7890"
                    autocomplete="tel"
                />
                <InputError :message="form.errors.phone" />
            </div>

            <div class="app-form-field">
                <Label for="business-location-code" required>Kode lokasi</Label>
                <Input
                    id="business-location-code"
                    v-model="form.location_code"
                    class="uppercase"
                    placeholder="contoh: UTAMA"
                />
                <p class="text-muted-foreground text-xs leading-5">
                    Kode singkat untuk perangkat kasir dan referensi toko. Huruf,
                    angka, titik, strip, atau garis bawah.
                </p>
                <InputError :message="form.errors.location_code" />
            </div>

            <div>
                <Button type="submit" :disabled="form.processing">
                    <Save class="size-4" />
                    Simpan
                </Button>
            </div>
        </form>
    </div>
</template>
