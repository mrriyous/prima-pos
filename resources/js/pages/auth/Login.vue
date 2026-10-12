<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import InputError from '@/components/form/InputError.vue';
import PasswordInput from '@/components/form/PasswordInput.vue';
import TextLink from '@/components/layout/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineProps<{
    status?: string;
    canResetPassword: boolean;
    username: string;
}>();
</script>

<template>
    <Head title="Masuk" />

    <div
        class="mx-auto my-auto flex w-full max-w-sm flex-col justify-center py-8"
    >
        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="flex flex-col gap-2 text-center lg:text-left">
                <h1 class="text-2xl font-bold tracking-tight">
                    Masuk ke PrimaPOS
                </h1>
                <!-- <p class="text-muted-foreground text-sm">
                    Belum punya akun?
                    <TextLink
                        href="/register"
                        class="text-primary font-medium"
                    >
                        Daftar
                    </TextLink>
                </p> -->
            </div>

            <div
                v-if="status"
                class="text-center text-sm font-medium text-emerald-600 lg:text-left"
            >
                {{ status }}
            </div>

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
                        <!-- <TextLink
                            v-if="canResetPassword"
                            :href="request()"
                            class="text-sm"
                        >
                            Lupa password?
                        </TextLink> -->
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

                <Button
                    type="submit"
                    size="lg"
                    class="w-full"
                    :disabled="processing"
                    data-test="login-button"
                >
                    <Spinner v-if="processing" />
                    {{ processing ? 'Memeriksa akun…' : 'Masuk' }}
                    <ArrowRight v-if="!processing" class="size-4" />
                </Button>
            </div>
        </Form>
    </div>
</template>
