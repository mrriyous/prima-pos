<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { PackageMinus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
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
import { Textarea } from '@/components/ui/textarea';
import type { InventoryProductOption } from '@/services/api/inventory';

const props = defineProps<{
    initialProduct?: InventoryProductOption | null;
}>();

const open = defineModel<boolean>('open', { default: false });
const product = ref<InventoryProductOption | null>(null);
const unitId = ref('');
const form = useForm({
    product_unit_id: 0,
    quantity: undefined as number | undefined,
    notes: '',
});

const qty = (value: number) =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(value);

const unit = computed(
    () =>
        product.value?.units.find((item) => String(item.id) === unitId.value) ??
        null,
);
const unitOptions = computed(() =>
    (product.value?.units ?? []).map((item) => ({
        value: String(item.id),
        label: item.is_base_unit
            ? `${item.name} (satuan dasar)`
            : `${item.name} · ${qty(item.conversion_quantity)} ${product.value?.unit}`,
    })),
);
const available = computed(() =>
    product.value && unit.value
        ? product.value.stock / unit.value.conversion_quantity
        : 0,
);
const baseQuantity = computed(() =>
    form.quantity && unit.value
        ? form.quantity * unit.value.conversion_quantity
        : 0,
);

watch(open, (value) => {
    if (!value) return;
    form.reset();
    form.clearErrors();
    product.value = props.initialProduct ?? null;
    unitId.value = defaultUnitId(product.value);
});
watch(product, (value) => {
    unitId.value = defaultUnitId(value);
});

function defaultUnitId(value: InventoryProductOption | null): string {
    if (!value) return '';
    const preferred = value.units.find((item) => item.is_base_unit);
    return String((preferred ?? value.units[0])?.id ?? '');
}

function submit(): void {
    form.product_unit_id = Number(unitId.value);
    form.post('/inventory/issues', {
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
                <DialogTitle>Stok keluar</DialogTitle>
                <DialogDescription>
                    Untuk rusak, kadaluarsa, atau pemakaian internal. Stok tidak
                    boleh minus.
                </DialogDescription>
            </DialogHeader>
            <form class="app-form-stack" @submit.prevent="submit">
                <div class="app-form-field">
                    <Label for="issue-product" required>Produk</Label>
                    <ProductSearchCombobox
                        id="issue-product"
                        v-model="product"
                        :disabled="form.processing"
                        :autofocus="!product"
                    />
                </div>
                <div class="app-form-field">
                    <Label for="issue-unit" required>Satuan</Label>
                    <CustomSelect
                        id="issue-unit"
                        v-model="unitId"
                        :options="unitOptions"
                        :disabled="!product"
                        placeholder="Pilih satuan"
                        :search-threshold="5"
                    />
                    <p
                        v-if="product && unit"
                        class="text-muted-foreground text-xs"
                    >
                        Tersedia {{ qty(available) }} {{ unit.name }} dari
                        {{ qty(product.stock) }} {{ product.unit }}
                    </p>
                    <InputError :message="form.errors.product_unit_id" />
                </div>
                <div class="app-form-field">
                    <Label for="issue-quantity" required>Jumlah keluar</Label>
                    <Input
                        id="issue-quantity"
                        v-model="form.quantity"
                        type="number"
                        min="0.0001"
                        step="0.0001"
                    />
                    <p
                        v-if="baseQuantity && unit && !unit.is_base_unit"
                        class="text-muted-foreground text-xs"
                    >
                        Setara {{ qty(baseQuantity) }} {{ product?.unit }}
                    </p>
                    <InputError :message="form.errors.quantity" />
                </div>
                <div class="app-form-field">
                    <Label for="issue-notes" required>Alasan</Label>
                    <Textarea
                        id="issue-notes"
                        v-model="form.notes"
                        placeholder="Contoh: kemasan rusak saat kirim, kadaluarsa, atau pemakaian toko"
                    />
                    <InputError :message="form.errors.notes" />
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
                        :disabled="form.processing || !product || !unitId"
                    >
                        <PackageMinus class="size-4" />
                        {{
                            form.processing
                                ? 'Menyimpan…'
                                : 'Simpan stok keluar'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
