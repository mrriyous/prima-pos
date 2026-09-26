<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

defineProps<{ passwordRules?: string[] }>();

defineOptions({
    layout: {
        title: 'Mulai menggunakan PrimaPOS',
        description: 'Coba gratis 14 hari. Termasuk satu mesin POS aktif.',
    },
});
</script>

<template>
    <Head title="Daftar" />

    <Form
        action="/register"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="app-form-stack"
    >
        <div class="app-form-field">
            <Label for="business_name" required>Nama bisnis</Label>
            <Input
                id="business_name"
                name="business_name"
                required
                autofocus
                autocomplete="organization"
                placeholder="Contoh: Toko Maju"
            />
            <InputError :message="errors.business_name" />
        </div>
        <div class="app-form-field">
            <Label for="location_name" required>Lokasi pertama</Label>
            <Input
                id="location_name"
                name="location_name"
                required
                placeholder="Contoh: Cabang Utama"
            />
            <InputError :message="errors.location_name" />
        </div>
        <div class="app-form-field">
            <Label for="name" required>Nama pemilik</Label>
            <Input id="name" name="name" required autocomplete="name" />
            <InputError :message="errors.name" />
        </div>
        <div class="app-form-field">
            <Label for="username" required>Username</Label>
            <Input
                id="username"
                name="username"
                required
                autocomplete="username"
            />
            <InputError :message="errors.username" />
        </div>
        <div class="app-form-field">
            <Label for="email" required>Email</Label>
            <Input
                id="email"
                name="email"
                type="email"
                required
                autocomplete="email"
            />
            <InputError :message="errors.email" />
        </div>
        <div class="app-form-field">
            <Label for="password" required>Password</Label>
            <PasswordInput
                id="password"
                name="password"
                required
                autocomplete="new-password"
            />
            <InputError :message="errors.password" />
        </div>
        <div class="app-form-field">
            <Label for="password_confirmation" required>Ulangi password</Label>
            <PasswordInput
                id="password_confirmation"
                name="password_confirmation"
                required
                autocomplete="new-password"
            />
            <InputError :message="errors.password_confirmation" />
        </div>

        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            {{ processing ? 'Membuat bisnis…' : 'Mulai trial 14 hari' }}
        </Button>

        <p class="text-muted-foreground text-center text-sm">
            Sudah punya akun? <TextLink href="/login">Login</TextLink>
        </p>
    </Form>
</template>
