<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import AppLogoIcon from "@/components/layout/AppLogoIcon.vue";
import CustomSelect from "@/components/form/CustomSelect.vue";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/ui/spinner";
import { browserStoreTimezone } from "@/lib/browserTimezone";

defineProps<{
    timezones: { value: string; label: string }[];
    countries: { value: string; label: string }[];
}>();

const form = useForm({
    business_name: "",
    location_name: "",
    location_code: "",
    address: "",
    city: "",
    zip_code: "",
    country: "Indonesia",
    timezone: browserStoreTimezone(),
});

function submit(): void {
    form.timezone = form.timezone || browserStoreTimezone();
    form.post("/onboarding");
}
</script>

<template>
    <Head title="Siapkan toko" />
    <main class="bg-background flex min-h-svh items-center justify-center px-4 py-10">
        <div class="w-full max-w-3xl">
            <AppLogoIcon variant="full" class="mx-auto mb-8 h-12 w-auto" />

            <form class="app-card app-card-body app-form-stack" @submit.prevent="submit">
                <div class="text-center w-full">
                    <h1 class="text-2xl font-semibold tracking-tight">Siapkan toko</h1>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Lengkapi identitas bisnis untuk melanjutkan.
                    </p>
                </div>

                <section class="space-y-4">
                    <div>
                        <h2 class="font-semibold">Identitas bisnis</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Masukan nama bisnis atau usaha Anda.
                        </p>
                    </div>
                    <div class="app-form-field">
                        <Label for="business_name" required>Nama bisnis</Label>
                        <Input
                            id="business_name"
                            v-model="form.business_name"
                            required
                            autofocus
                            autocomplete="organization"
                            placeholder="PT Maju Jaya"
                        />
                        <InputError :message="form.errors.business_name" />
                    </div>
                </section>

                <section class="space-y-4 border-t pt-6">
                    <div>
                        <h2 class="font-semibold">Lokasi Pertama</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            Data lokasi toko digunakan untuk identifikasi lokasi usaha Anda.
                        </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="app-form-field">
                            <Label for="location_name" required>Nama Lokasi</Label>
                            <Input
                                id="location_name"
                                v-model="form.location_name"
                                required
                                autocomplete="organization-title"
                                placeholder="Maju Jaya Kemang"
                            />
                            <InputError :message="form.errors.location_name" />
                        </div>
                        <div class="app-form-field">
                            <Label for="location_code" required>Kode Lokasi</Label>
                            <Input
                                id="location_code"
                                v-model="form.location_code"
                                required
                                maxlength="30"
                                class="uppercase"
                                placeholder="KMG"
                            />
                            <p class="text-muted-foreground text-xs leading-5">
                                Awalan nomor struk. Gunakan kode singkat yang mudah dikenali.
                            </p>
                            <InputError :message="form.errors.location_code" />
                        </div>
                    </div>

                    <div class="app-form-field">
                        <Label for="address" required>Alamat</Label>
                        <Input
                            id="address"
                            v-model="form.address"
                            required
                            autocomplete="street-address"
                            placeholder="Jl. Kemang Raya No. 10"
                        />
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="app-form-field">
                            <Label for="city" required>Kota atau kabupaten</Label>
                            <Input
                                id="city"
                                v-model="form.city"
                                required
                                autocomplete="address-level2"
                                placeholder="Jakarta Selatan"
                            />
                            <InputError :message="form.errors.city" />
                        </div>
                        <div class="app-form-field">
                            <Label for="zip_code" required>Kode pos</Label>
                            <Input
                                id="zip_code"
                                v-model="form.zip_code"
                                required
                                autocomplete="postal-code"
                                inputmode="numeric"
                                placeholder="12730"
                            />
                            <InputError :message="form.errors.zip_code" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="app-form-field">
                            <Label for="country" required>Negara</Label>
                            <CustomSelect
                                id="country"
                                v-model="form.country"
                                :options="countries"
                                placeholder="Pilih negara"
                                :search-threshold="5"
                            />
                            <InputError :message="form.errors.country" />
                        </div>
                        <div class="app-form-field">
                            <Label for="timezone" required>Zona waktu</Label>
                            <CustomSelect
                                id="timezone"
                                v-model="form.timezone"
                                :options="timezones"
                                placeholder="Pilih zona waktu"
                            />
                            <InputError :message="form.errors.timezone" />
                        </div>
                    </div>
                </section>

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="
                        form.processing ||
                        !form.business_name.trim() ||
                        !form.location_name.trim() ||
                        !form.location_code.trim()
                    "
                >
                    <Spinner v-if="form.processing" />
                    Buat toko
                </Button>
            </form>
        </div>
    </main>
</template>
