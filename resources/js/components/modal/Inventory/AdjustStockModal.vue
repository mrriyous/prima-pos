<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ClipboardCheck } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
import ProductSearchCombobox from '@/components/products/ProductSearchCombobox.vue';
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
import type { InventoryProductOption } from '@/services/api/inventory';

const props = defineProps<{
    initialProduct?: InventoryProductOption | null;
}>();

const open = defineModel<boolean>('open', { default: false });
const product = ref<InventoryProductOption | null>(null);
const form = useForm({
    product_id: 0,
    counted_quantity: undefined as number | undefined,
    reason: '',
});

const qty = (value: number) =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);

watch(open, (value) => {
    if (!value) return;
    form.reset();
    form.clearErrors();
    product.value = props.initialProduct ?? null;
    form.counted_quantity = product.value?.stock;
});
watch(product, (value) => {
    form.counted_quantity = value ? value.stock : undefined;
});

function submit(): void {
    form.product_id = product.value?.id ?? 0;
    form.post('/inventory/adjustments', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Stok opname</DialogTitle>
                <DialogDescription>
                    Masukkan jumlah fisik dalam satuan dasar. Selisih dicatat
                    permanen di ledger.
                </DialogDescription>
            </DialogHeader>
            <form class="app-form-stack" @submit.prevent="submit">
                <div class="app-form-field">
                    <Label for="adjust-product" required>Produk</Label>
                    <ProductSearchCombobox
                        id="adjust-product"
                        v-model="product"
                        :disabled="form.processing"
                        :autofocus="!product"
                    />
                    <p v-if="product" class="text-muted-foreground text-xs">
                        Stok sistem {{ qty(product.stock) }} {{ product.unit }}
                    </p>
                    <InputError :message="form.errors.product_id" />
                </div>
                <div class="app-form-field">
                    <Label for="counted-quantity" required
                        >Jumlah terhitung</Label
                    >
                    <Input
                        id="counted-quantity"
                        v-model="form.counted_quantity"
                        type="number"
                        min="0"
                        step="0.0001"
                    />
                    <InputError :message="form.errors.counted_quantity" />
                </div>
                <div class="app-form-field">
                    <Label for="adjustment-reason" required
                        >Alasan selisih</Label
                    >
                    <Input
                        id="adjustment-reason"
                        v-model="form.reason"
                        placeholder="Contoh: hasil stok opname bulanan"
                    />
                    <InputError :message="form.errors.reason" />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Batal</Button
                    >
                    <Button
                        type="submit"
                        :disabled="form.processing || !product"
                    >
                        <ClipboardCheck class="size-4" />Simpan penyesuaian
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
