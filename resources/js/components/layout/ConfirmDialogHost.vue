<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useConfirmDialogHost } from '@/composables/useConfirmDialog';

const { state, confirm, cancel } = useConfirmDialogHost();

function onOpenChange(open: boolean): void {
    if (!open) {
        cancel();
    }
}
</script>

<template>
    <Dialog :open="state.open" @update:open="onOpenChange">
        <DialogContent class="z-[100]" overlay-class="z-[100]">
            <DialogHeader>
                <DialogTitle>{{ state.title }}</DialogTitle>
                <DialogDescription v-if="state.description">
                    {{ state.description }}
                </DialogDescription>
            </DialogHeader>
            <div
                v-if="state.warning"
                class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
            >
                {{ state.warning }}
            </div>
            <DialogFooter>
                <Button type="button" variant="outline" @click="cancel">
                    {{ state.cancelLabel }}
                </Button>
                <Button
                    type="button"
                    :variant="
                        state.variant === 'default' ? 'default' : 'destructive'
                    "
                    :disabled="state.confirmDisabled"
                    @click="confirm"
                >
                    {{ state.confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
