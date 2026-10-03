<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import type { ProductBarcodeRow, ProductUnitRow } from '@/types';

const props = defineProps<{
    productId: number;
    barcode: ProductBarcodeRow | null;
    units: ProductUnitRow[];
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    barcode: '',
    product_unit_id: '',
    label: '',
    is_primary: false,
});
const unitOptions = computed(() =>
    props.units.map((unit) => ({
        value: String(unit.id),
        label: unit.option_label,
    })),
);

function isOnlyBarcodeOf(unitId: string): boolean {
    const unit = props.units.find((row) => String(row.id) === unitId);
    if (!unit) return false;
    const ownCount = props.barcode?.product_unit_id === unit.id ? 1 : 0;

    return unit.barcode_count - ownCount === 0;
}

const onlyBarcode = computed(() => isOnlyBarcodeOf(form.product_unit_id));
const primaryLocked = computed(
    () => onlyBarcode.value || (Boolean(props.barcode?.is_primary) && form.product_unit_id === String(props.barcode?.product_unit_id)),
);
const primaryHint = computed(() => {
    if (onlyBarcode.value)
        return 'Barcode pertama sebuah satuan otomatis menjadi Barcode Utama.';
    if (primaryLocked.value)
        return 'Jadikan barcode lain sebagai Barcode Utama untuk memindahkannya.';

    return 'Barcode Utama akan dicetak di label dan struk untuk satuan ini.';
});

watch(
    () => form.product_unit_id,
    () => {
        form.is_primary = primaryLocked.value;
    },
);

watch([() => open.value, () => props.barcode?.id], ([isOpen]) => {
    if (!isOpen) return;
    const defaultUnit =
        props.units.find((unit) => unit.is_default_sale_unit) ?? props.units[0];
    const unitId = String(
        props.barcode?.product_unit_id ?? defaultUnit?.id ?? '',
    );
    form.clearErrors();
    form.defaults({
        barcode: props.barcode?.barcode ?? '',
        product_unit_id: unitId,
        label: props.barcode?.label ?? '',
        is_primary:
            Boolean(props.barcode?.is_primary) || isOnlyBarcodeOf(unitId),
    });
    form.reset();
});

function submit(): void {
    const options = {
        preserveScroll: true,
        preserveState: true,
        only: ['units', 'barcodes'],
        onSuccess: () => {
            open.value = false;
        },
    };

    if (props.barcode) {
        form.transform(({ barcode: _barcode, ...data }) => ({
            ...data,
            is_primary: data.is_primary && !primaryLocked.value,
        })).put(
            `/products/${props.productId}/barcodes/${props.barcode.id}`,
            options,
        );
    } else {
        form.transform((data) => data).post(
            `/products/${props.productId}/barcodes`,
            options,
        );
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{ barcode ? 'Edit barcode' : 'Tambah barcode' }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        barcode
                            ? 'Kode barcode tidak bisa diubah. Bila salah ketik, hapus barcode ini lalu tambahkan yang benar.'
                            : 'Scan barcode di kemasan atau ketik kodenya, lalu pilih satuan yang dijual dengan barcode ini.'
                    }}
                </DialogDescription>
            </DialogHeader>
            <form class="app-form-stack" @submit.prevent="submit">
                <div class="app-form-field">
                    <Label for="manage-barcode-code" :required="!barcode"
                        >Barcode</Label
                    >
                    <Input
                        id="manage-barcode-code"
                        v-model="form.barcode"
                        class="font-mono"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="8991234567890"
                        :disabled="Boolean(barcode)"
                    />
                    <InputError :message="form.errors.barcode" />
                </div>
                <div class="app-form-field">
                    <Label for="manage-barcode-unit" required>Satuan</Label>
                    <CustomSelect
                        id="manage-barcode-unit"
                        v-model="form.product_unit_id"
                        :options="unitOptions"
                        placeholder="Pilih satuan"
                    />
                    <InputError :message="form.errors.product_unit_id" />
                </div>
                <div class="app-form-field">
                    <Label for="manage-barcode-label">Keterangan</Label>
                    <Input
                        id="manage-barcode-label"
                        v-model="form.label"
                        placeholder="Contoh: Kemasan lama"
                        maxlength="50"
                        autocomplete="off"
                    />
                    <InputError :message="form.errors.label" />
                </div>
                <label
                    class="flex items-start gap-3 rounded-lg border p-3"
                    :class="primaryLocked ? 'bg-muted/40' : 'cursor-pointer'"
                >
                    <Checkbox
                        v-model="form.is_primary"
                        class="mt-0.5"
                        :disabled="primaryLocked"
                    />
                    <span>
                        <span class="block text-sm font-medium">Barcode Utama</span>
                        <span class="text-muted-foreground mt-0.5 block text-xs leading-5">
                            {{ primaryHint }}
                        </span>
                    </span>
                </label>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Batal</Button
                    >
                    <Button
                        type="submit"
                        :disabled="
                            form.processing || (!barcode && !form.barcode.trim())
                        "
                    >
                        <Save class="size-4" />
                        {{ form.processing ? 'Menyimpan…' : 'Simpan barcode' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
