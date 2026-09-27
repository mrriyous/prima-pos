<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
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

const props = defineProps<{
    shiftId: number | null;
    cashierName?: string | null;
    machineName?: string | null;
}>();

const open = defineModel<boolean>('open', { default: false });
const notes = ref('');
const processing = ref(false);
const errors = ref<Record<string, string>>({});

watch(open, (value) => {
    if (value) {
        notes.value = '';
        errors.value = {};
    }
});

function submit(): void {
    if (!props.shiftId) {
        return;
    }
    processing.value = true;
    router.post(
        `/shifts/${props.shiftId}/stop`,
        { notes: notes.value },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
            },
            onSuccess: () => {
                open.value = false;
            },
            onError: (responseErrors) => {
                errors.value = responseErrors;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Hentikan Shift?</DialogTitle>
                <DialogDescription>
                    {{ cashierName || 'Kasir' }}
                    <template v-if="machineName">
                        · {{ machineName }}
                    </template>
                    akan dilepas dari mesin. Kas sistem dicatat sebagai tutup
                    tanpa hitung fisik.
                </DialogDescription>
            </DialogHeader>
            <div class="app-form-field">
                <Label for="force-close-notes" required>Alasan</Label>
                <Input
                    id="force-close-notes"
                    v-model="notes"
                    placeholder="Contoh: kasir meninggalkan mesin"
                />
                <InputError :message="errors.notes || errors.shift" />
            </div>
            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="processing"
                    @click="open = false"
                    >Batal</Button
                >
                <Button
                    variant="outline"
                    class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                    :disabled="processing || notes.trim().length < 5"
                    @click="submit"
                >
                    {{ processing ? 'Menghentikan…' : 'Hentikan Shift' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
