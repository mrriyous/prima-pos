<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ArrowRight, Clock, Mail } from '@lucide/vue';
import { onUnmounted, ref } from 'vue';
import InputError from '@/components/form/InputError.vue';
import PasswordInput from '@/components/form/PasswordInput.vue';
import PasswordStrength from '@/components/form/PasswordStrength.vue';
import PhoneInput, { type PhoneData } from '@/components/form/PhoneInput.vue';
import TextLink from '@/components/layout/TextLink.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { browserStoreTimezone } from '@/lib/browserTimezone';
import { errorMessage, http, validationErrors } from '@/services/api';

defineProps<{
    countries: {
        name: string;
        code: string;
        emoji: string;
        image: string;
        slug: string;
        dialCodes: string | string[];
    }[];
}>();

const name = ref('');
const email = ref('');
const phone = ref<PhoneData | string>('');
const password = ref('');
const passwordConfirmation = ref('');
const acceptedTerms = ref(false);
const processing = ref(false);
const formErrors = ref<Record<string, string>>({});

const verifying = ref(false);
const verificationCode = ref('');
const verificationProcessing = ref(false);
const verificationError = ref('');
const resendProcessing = ref(false);
const timeRemaining = ref('30:00');
let countdownTimer: ReturnType<typeof setInterval> | null = null;

function phoneNumber(): string {
    if (typeof phone.value === 'object' && phone.value.phone_number_full) {
        return phone.value.phone_number_full;
    }
    return '';
}

function payload() {
    return {
        name: name.value,
        email: email.value,
        phone: phoneNumber(),
        password: password.value,
        password_confirmation: passwordConfirmation.value,
        timezone: browserStoreTimezone(),
        terms: acceptedTerms.value,
    };
}

function startCountdown(expiresAt: string): void {
    if (countdownTimer) clearInterval(countdownTimer);
    const expiry = new Date(expiresAt).getTime();
    const tick = () => {
        const diff = expiry - Date.now();
        if (diff <= 0) {
            timeRemaining.value = '00:00';
            if (countdownTimer) clearInterval(countdownTimer);
            return;
        }
        const minutes = Math.floor(diff / 60000);
        const seconds = Math.floor((diff % 60000) / 1000);
        timeRemaining.value = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    };
    tick();
    countdownTimer = setInterval(tick, 1000);
}

onUnmounted(() => {
    if (countdownTimer) clearInterval(countdownTimer);
});

async function submit(): Promise<void> {
    processing.value = true;
    formErrors.value = {};
    try {
        const response = await http.post('/register', payload());
        if (response.data.email_verification_expires_at) {
            verifying.value = true;
            startCountdown(response.data.email_verification_expires_at);
        }
    } catch (error) {
        formErrors.value = validationErrors(error);
        if (!Object.keys(formErrors.value).length) {
            formErrors.value = {
                email: errorMessage(error, 'Pendaftaran gagal. Coba lagi.'),
            };
        }
    } finally {
        processing.value = false;
    }
}

async function verifyCode(): Promise<void> {
    if (verificationCode.value.length !== 6) {
        verificationError.value = 'Masukkan 6 digit kode.';
        return;
    }
    verificationProcessing.value = true;
    verificationError.value = '';
    try {
        const response = await http.post('/register', {
            ...payload(),
            verification_code: verificationCode.value,
        });
        router.visit(response.data.redirect || '/onboarding');
    } catch (error) {
        const errors = validationErrors(error);
        verificationError.value =
            errors.code ||
            errors.email ||
            errorMessage(error, 'Kode tidak sesuai.');
        verificationProcessing.value = false;
    }
}

async function resend(): Promise<void> {
    resendProcessing.value = true;
    verificationError.value = '';
    try {
        const response = await http.post('/register/resend-code', {
            name: name.value,
            email: email.value,
        });
        if (response.data.email_verification_expires_at) {
            startCountdown(response.data.email_verification_expires_at);
        }
    } catch (error) {
        verificationError.value = errorMessage(
            error,
            'Kode tidak dapat dikirim ulang.',
        );
    } finally {
        resendProcessing.value = false;
    }
}
</script>

<template>
    <Head title="Daftar" />

    <div
        v-if="verifying"
        class="mx-auto flex w-full max-w-lg flex-col gap-6 py-10 text-center"
    >
        <div class="flex flex-col items-center gap-2">
            <div
                class="bg-primary/10 text-primary flex size-16 items-center justify-center rounded-full"
            >
                <Mail class="size-8" />
            </div>
            <h1 class="text-2xl font-semibold tracking-tight">
                Cek email Anda
            </h1>
            <p class="text-muted-foreground text-sm">
                Kode 6 digit dikirim ke
                <span class="text-foreground font-semibold">{{ email }}</span>
            </p>
        </div>

        <div class="flex flex-col items-center gap-4">
            <InputOTP
                v-model="verificationCode"
                :maxlength="6"
                :disabled="verificationProcessing"
                autofocus
                @complete="verifyCode"
            >
                <InputOTPGroup class="gap-2">
                    <InputOTPSlot
                        v-for="index in 6"
                        :key="index"
                        :index="index - 1"
                        class="size-12 rounded-lg text-lg first:rounded-lg last:rounded-lg"
                    />
                </InputOTPGroup>
            </InputOTP>
            <InputError :message="verificationError" />
            <p
                class="text-muted-foreground flex items-center gap-2 text-sm"
            >
                <Clock class="size-4" />
                Kode berakhir dalam
                <span class="text-foreground font-semibold tabular-nums">{{
                    timeRemaining
                }}</span>
            </p>
            <button
                type="button"
                class="text-primary text-sm font-medium underline underline-offset-4 disabled:opacity-50"
                :disabled="resendProcessing"
                @click="resend"
            >
                {{ resendProcessing ? 'Mengirim…' : 'Kirim ulang kode' }}
            </button>
        </div>

        <Button
            type="button"
            class="w-full"
            :disabled="verificationProcessing || verificationCode.length !== 6"
            @click="verifyCode"
        >
            <Spinner v-if="verificationProcessing" />
            Verifikasi email
            <ArrowRight v-if="!verificationProcessing" class="size-4" />
        </Button>
    </div>

    <form
        v-else
        class="mx-auto flex w-full flex-col gap-6 py-8 sm:max-w-lg md:max-w-xl lg:max-w-2xl"
        @submit.prevent="submit"
    >
        <div class="flex flex-col gap-2 text-center lg:text-left">
            <h1 class="text-2xl font-bold tracking-tight">Buat akun Anda</h1>
            <p class="text-muted-foreground text-sm">
                Sudah punya akun?
                <TextLink href="/login" class="text-primary font-medium"
                    >Masuk</TextLink
                >
            </p>
        </div>

        <div class="app-form-field">
            <Label for="name" required>Nama Lengkap</Label>
            <Input
                id="name"
                v-model="name"
                required
                autofocus
                autocomplete="name"
                placeholder="Nama Anda"
            />
            <InputError :message="formErrors.name" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="app-form-field">
                <Label for="email" required>Email</Label>
                <Input
                    id="email"
                    v-model="email"
                    type="email"
                    required
                    autocomplete="email"
                    placeholder="nama@toko.com"
                />
                <InputError :message="formErrors.email" />
            </div>
            <div class="app-form-field">
                <Label for="phone" required>Nomor Telepon</Label>
                <PhoneInput
                    id="phone"
                    v-model="phone"
                    :countries="countries"
                    placeholder="812 3456 7890"
                    class=""
                />
                <InputError :message="formErrors.phone" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="app-form-field">
                <Label for="password" required>Password</Label>
                <PasswordInput
                    id="password"
                    v-model="password"
                    required
                    autocomplete="new-password"
                />
                <InputError :message="formErrors.password" />
            </div>
            <div class="app-form-field">
                <Label for="password_confirmation" required
                    >Konfirmasi Password</Label
                >
                <PasswordInput
                    id="password_confirmation"
                    v-model="passwordConfirmation"
                    required
                    autocomplete="new-password"
                />
                <InputError :message="formErrors.password_confirmation" />
            </div>
        </div>

        <PasswordStrength
            :password="password"
            :confirmation="passwordConfirmation"
        />

        <div class="app-form-field">
            <Label for="terms" class="items-start gap-3">
                <Checkbox
                    id="terms"
                    v-model="acceptedTerms"
                    class="mt-0.5"
                />
                <span class="text-sm leading-relaxed font-normal">
                    Saya menyetujui
                    <a
                        href="/terms"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-primary underline underline-offset-4"
                        @click.stop
                        >Syarat dan Ketentuan</a
                    >
                    dan
                    <a
                        href="/privacy-policy"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-primary underline underline-offset-4"
                        @click.stop
                        >Kebijakan Privasi</a
                    >
                </span>
            </Label>
            <InputError :message="formErrors.terms" />
        </div>

        <Button
            type="submit"
            size="lg"
            class="w-full"
            :disabled="processing"
            data-test="register-user-button"
        >
            <Spinner v-if="processing" />
            {{ processing ? 'Mengirim kode…' : 'Buat akun' }}
            <ArrowRight v-if="!processing" class="size-4" />
        </Button>
    </form>
</template>
