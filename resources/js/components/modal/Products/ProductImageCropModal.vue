<script setup lang="ts">
import { Cropper } from 'vue-advanced-cropper';
import 'vue-advanced-cropper/dist/style.css';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type ProductImageCrop = {
    left: number;
    top: number;
    width: number;
    height: number;
};

const props = defineProps<{
    open: boolean;
    imageSrc: string;
    originalFileName: string;
}>();
const emit = defineEmits<{
    'update:open': [value: boolean];
    crop: [value: { coordinates: ProductImageCrop; preview: File }];
}>();
const cropper = ref<InstanceType<typeof Cropper> | null>(null);

function applyCrop(): void {
    const result = cropper.value?.getResult();
    if (!result?.canvas || !result.coordinates) return;

    const { left, top, width, height } = result.coordinates;
    result.canvas.toBlob(
        (blob) => {
            if (!blob) return;
            const baseName =
                props.originalFileName.replace(/\.[^.]+$/, '') || 'produk';
            emit('crop', {
                coordinates: { left, top, width, height },
                preview: new File([blob], `${baseName}.webp`, {
                    type: 'image/webp',
                }),
            });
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
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Potong gambar produk</DialogTitle>
                <p class="text-muted-foreground mt-1 text-sm">
                    Geser dan perbesar gambar. Area persegi ini akan dipakai di
                    daftar produk dan kasir.
                </p>
            </DialogHeader>
            <div
                class="h-[min(62vh,600px)] min-h-80 overflow-hidden rounded-lg border bg-slate-100"
            >
                <Cropper
                    v-if="imageSrc"
                    ref="cropper"
                    class="h-full"
                    :src="imageSrc"
                    :stencil-props="{ aspectRatio: 1 }"
                />
            </div>
            <DialogFooter class="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="emit('update:open', false)"
                >
                    Batal
                </Button>
                <Button type="button" @click="applyCrop">Gunakan gambar</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
