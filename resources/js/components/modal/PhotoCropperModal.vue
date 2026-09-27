<script setup lang="ts">
import { ref, watch } from 'vue';
import { Cropper } from 'vue-advanced-cropper';
import 'vue-advanced-cropper/dist/style.css';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = withDefaults(
    defineProps<{
        open: boolean;
        imageSrc: string;
        originalFileName?: string;
        aspectRatio?: number;
    }>(),
    { aspectRatio: 1 },
);
const emit = defineEmits<{
    'update:open': [value: boolean];
    crop: [file: File];
}>();
const cropper = ref<InstanceType<typeof Cropper> | null>(null);

function applyCrop() {
    const canvas = cropper.value?.getResult().canvas;
    if (!canvas) return;
    const fileName = `${props.originalFileName?.replace(/\.[^.]+$/, '') || 'avatar'}.webp`;
    canvas.toBlob(
        (blob) => {
            if (!blob) return;
            emit('crop', new File([blob], fileName, { type: 'image/webp' }));
            emit('update:open', false);
        },
        'image/webp',
        0.9,
    );
}

watch(
    () => props.open,
    (open) => {
        if (!open) cropper.value?.reset();
    },
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Atur foto profil</DialogTitle>
                <p class="text-muted-foreground mt-1 text-sm">
                    Geser dan perbesar foto hingga tampilannya sesuai.
                </p>
            </DialogHeader>
            <div
                class="h-[min(55vh,520px)] min-h-72 overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-900"
            >
                <Cropper
                    v-if="imageSrc"
                    ref="cropper"
                    class="h-full"
                    :src="imageSrc"
                    :stencil-props="{ aspectRatio }"
                />
            </div>
            <DialogFooter class="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="emit('update:open', false)"
                    >Batal</Button
                >
                <Button type="button" @click="applyCrop">Gunakan foto</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
