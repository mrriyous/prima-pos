<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

const props = defineProps<{
    status?: string;
    canResetPassword: boolean;
    username: string;
}>();

defineOptions({
    layout: {
        title: 'Login PrimaPOS',
        description: 'Masuk ke pusat pengelolaan PrimaPOS.',
    },
});
</script>

<template>
    <Head title="Masuk" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <div
        class="bg-primary/10 text-primary mb-2 flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold"
    >
        <ShieldCheck class="size-4" /> Portal admin
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-5">
            <div class="app-form-field">
                <Label for="username" required>Email atau username</Label>
                <Input
                    id="username"
                    name="username"
                    :default-value="username"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="Email atau username"
                />
                <InputError :message="errors.username" />
            </div>

            <div class="app-form-field">
                <div class="flex items-center justify-between">
                    <Label for="password" required>Password</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm"
                    >
                        Lupa password?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <Label for="remember" class="flex items-center gap-3">
                <Checkbox id="remember" name="remember" />
                <span class="text-sm">Ingat saya</span>
            </Label>

            <Button type="submit" class="w-full" :disabled="processing">
                <Spinner v-if="processing" />
                {{ processing ? 'Memeriksa akun…' : 'Login' }}
            </Button>
        </div>

        <p class="text-muted-foreground text-center text-sm">
            Belum punya bisnis?
            <TextLink href="/register">Coba gratis 14 hari</TextLink>
        </p>
    </Form>
</template>
