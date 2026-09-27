<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
import PhoneInput, { type Country, type PhoneData } from '@/components/form/PhoneInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type BusinessInfo = {
    name: string;
    address: string | null;
    phone: string | null;
};

const props = defineProps<{
    open: boolean;
    business: BusinessInfo;
    phoneCountries: Country[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const phone = ref<PhoneData | string>('');

function submittedPhone(): string {
    if (typeof phone.value === 'object' && phone.value.phone_number_full) {
        return phone.value.phone_number_full;
    }

    return typeof phone.value === 'string' ? phone.value : '';
}

const form = useForm({
    name: '',
    address: '',
    phone: '',
});

function resetForm(): void {
    form.name = props.business.name;
    form.address = props.business.address ?? '';
    form.phone = props.business.phone ?? '';
    phone.value = props.business.phone ?? '';
    form.clearErrors();
}

watch(
    () => [props.open, props.business] as const,
    ([open]) => {
        if (!open) return;
        resetForm();
    },
);

function close(): void {
    emit('update:open', false);
}

function submit(): void {
    form.phone = submittedPhone();
    form.patch('/settings/business', {
        preserveScroll: true,
        onSuccess: () => close(),
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="top-0 right-0 bottom-0 left-0 flex h-dvh max-h-dvh w-full max-w-none translate-x-0 translate-y-0 flex-col gap-0 overflow-hidden rounded-none p-0 sm:top-[50%] sm:right-auto sm:bottom-auto sm:left-[50%] sm:h-auto sm:max-h-[95vh] sm:max-w-4xl! sm:translate-x-[-50%] sm:translate-y-[-50%] sm:rounded-lg"
            :show-close-button="false"
        >
            <div class="shrink-0 border-b bg-white px-4 py-4 sm:px-6">
                <DialogHeader class="gap-1 text-left">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <DialogTitle class="text-lg font-semibold tracking-tight sm:text-2xl">
                            Ubah informasi bisnis
                        </DialogTitle>
                        <div class="hidden gap-2 md:flex md:shrink-0">
                            <Button type="button" variant="outline" @click="close">Batal</Button>
                            <Button type="button" :disabled="form.processing" @click="submit">
                                Simpan
                            </Button>
                        </div>
                    </div>
                </DialogHeader>
                <DialogDescription class="sr-only">
                    Nama, alamat, dan telepon yang tampil di struk.
                </DialogDescription>
            </div>

            <div class="flex min-h-0 flex-1 flex-col overflow-hidden">
                <div class="min-h-0 flex-1 overflow-x-hidden overflow-y-auto">
                    <form class="space-y-8 px-4 py-4 md:p-6" @submit.prevent="submit">
                        <section class="space-y-5 pb-4">
                            <h2 class="flex items-center gap-2 pb-2 text-xl font-semibold">
                                <span class="bg-primary/10 text-primary flex size-8 items-center justify-center rounded-lg">
                                    <Building2 class="size-4" />
                                </span>
                                Informasi bisnis
                            </h2>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="app-form-field">
                                    <Label for="edit-business-name" required>Nama Bisnis</Label>
                                    <Input
                                        id="edit-business-name"
                                        v-model="form.name"
                                        placeholder="contoh: Toko Prima"
                                        autocomplete="organization"
                                    />
                                    <InputError :message="form.errors.name" />
                                </div>
                                <div class="app-form-field">
                                    <Label for="edit-business-phone">Telepon</Label>
                                    <PhoneInput
                                        id="edit-business-phone"
                                        v-model="phone"
                                        class="w-full"
                                        :countries="phoneCountries"
                                        default-country-code="ID"
                                        placeholder="812 3456 7890"
                                    />
                                    <InputError :message="form.errors.phone" />
                                </div>
                            </div>
                            <div class="app-form-field">
                                <Label for="edit-business-address">Alamat Utama</Label>
                                <Textarea
                                    id="edit-business-address"
                                    v-model="form.address"
                                    rows="3"
                                    placeholder="contoh: Jl. Raya Jakarta No. 123, Jakarta Selatan"
                                />
                                <InputError :message="form.errors.address" />
                            </div>
                        </section>
                    </form>
                </div>
                <div class="flex shrink-0 gap-2 border-t bg-white px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:hidden">
                    <Button type="button" variant="outline" class="h-11 min-w-0 flex-1" @click="close">
                        Batal
                    </Button>
                    <Button type="button" class="h-11 min-w-0 flex-1" :disabled="form.processing" @click="submit">
                        Simpan
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
