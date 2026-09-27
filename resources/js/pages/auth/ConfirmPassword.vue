<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/form/InputError.vue';
import PasswordInput from '@/components/form/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Konfirmasi kata sandi',
        description:
            'Ini adalah area aman. Konfirmasikan kata sandi sebelum melanjutkan.',
    },
});
</script>

<template>
    <Head title="Konfirmasi kata sandi" />

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
    >
        <div class="space-y-6">
            <div class="app-form-field">
                <Label htmlFor="password" required>Kata sandi</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                    autofocus
                />

                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center">
                <Button
                    class="w-full"
                    :disabled="processing"
                    data-test="confirm-password-button"
                >
                    <Spinner v-if="processing" />
                    Konfirmasi kata sandi
                </Button>
            </div>
        </div>
    </Form>
</template>
