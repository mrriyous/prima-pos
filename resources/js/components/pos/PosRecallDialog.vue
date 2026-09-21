<script setup lang="ts">
import { Clock3, LoaderCircle, RotateCcw } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { HeldTransaction } from '@/services/api/pos';

defineProps<{
    transactions: HeldTransaction[];
    loading: boolean;
    recallingId: number | null;
}>();

const emit = defineEmits<{
    recall: [id: number];
}>();

const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Recall transaksi</DialogTitle>
                <DialogDescription>
                    Pilih transaksi yang sebelumnya di-Hold pada mesin POS ini.
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="loading"
                class="text-muted-foreground flex min-h-40 items-center justify-center gap-2 text-sm"
            >
                <LoaderCircle class="size-4 animate-spin" />
                Memuat transaksi…
            </div>

            <div
                v-else-if="!transactions.length"
                class="bg-muted/40 flex min-h-40 flex-col items-center justify-center rounded-lg border border-dashed px-6 text-center"
            >
                <RotateCcw class="text-muted-foreground mb-3 size-6" />
                <p class="font-medium">Belum ada transaksi Hold</p>
                <p class="text-muted-foreground mt-1 text-sm">
                    Transaksi yang di-Hold akan muncul di sini.
                </p>
            </div>

            <div v-else class="max-h-[26rem] space-y-2 overflow-y-auto pr-1">
                <Button
                    v-for="transaction in transactions"
                    :key="transaction.id"
                    type="button"
                    variant="outline"
                    class="hover:border-primary/40 hover:bg-accent h-auto w-full justify-start rounded-lg p-4 text-left whitespace-normal"
                    :disabled="recallingId !== null"
                    @click="emit('recall', transaction.id)"
                >
                    <span class="min-w-0 flex-1">
                        <span class="flex items-start justify-between gap-4">
                            <span class="font-semibold">
                                {{ transaction.item_count }} item
                            </span>
                            <span class="font-semibold tabular-nums">
                                {{ transaction.total_formatted }}
                            </span>
                        </span>
                        <span
                            class="text-muted-foreground mt-1 block truncate text-xs font-normal"
                        >
                            {{ transaction.item_names.join(', ') }}
                        </span>
                        <span
                            class="text-muted-foreground mt-2 flex items-center gap-1.5 text-xs font-normal"
                        >
                            <Clock3 class="size-3.5" />
                            {{ transaction.held_at_formatted }} ·
                            {{ transaction.held_by }}
                        </span>
                    </span>
                    <LoaderCircle
                        v-if="recallingId === transaction.id"
                        class="ml-3 size-4 animate-spin"
                    />
                    <RotateCcw v-else class="text-primary ml-3 size-4" />
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
