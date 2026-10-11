<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { watch } from 'vue';
import InputError from '@/components/form/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { CurrencyInput } from '@/components/ui/currency-input';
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
import type { ProductUnitRow } from '@/types';

const props = defineProps<{
    productId: number;
    baseUnit: string;
    unit: ProductUnitRow | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    name: '',
    abbreviation: '',
    conversion_quantity: '' as number | string,
    price: null as number | null,
    price_wholesale: null as number | null,
    is_default_sale_unit: false,
    is_default_purchase_unit: false,
    allows_decimal_quantity: false,
    barcode: '',
});

watch([() => open.value, () => props.unit?.id], ([isOpen]) => {
    if (!isOpen) return;
    form.clearErrors();
    form.defaults({
        name: props.unit?.name ?? '',
        abbreviation: props.unit?.abbreviation ?? '',
        conversion_quantity: props.unit?.conversion_quantity ?? '',
        price: props.unit?.price ?? null,
        price_wholesale: props.unit?.price_wholesale ?? null,
        is_default_sale_unit: props.unit?.is_default_sale_unit ?? false,
        is_default_purchase_unit: props.unit?.is_default_purchase_unit ?? false,
        allows_decimal_quantity: props.unit?.allows_decimal_quantity ?? false,
        barcode: '',
    });
    form.reset();
});

function submit(): void {
    const options = {
        preserveScroll: true,
        preserveState: true,
        only: ['product', 'units', 'barcodes'],
        onSuccess: () => {
            open.value = false;
        },
    };
    const request = form.transform(({ barcode, ...data }) => {
        if (!props.unit) return { ...data, barcode };
        return props.unit.is_base_unit
            ? { ...data, conversion_quantity: undefined }
            : data;
    });

    if (props.unit) {
        request.put(
            `/products/${props.productId}/units/${props.unit.id}`,
            options,
        );
    } else {
        request.post(`/products/${props.productId}/units`, options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{ unit ? 'Edit satuan' : 'Tambah satuan' }}
                </DialogTitle>
                <DialogDescription>
                    Satuan lain dihitung dari jumlah satuan dasar di dalamnya,
                    misalnya 1 Dus berisi 40 Piece.
                </DialogDescription>
            </DialogHeader>
            <form class="app-form-stack" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_9rem]">
                    <div class="app-form-field">
                        <Label for="unit-name" required>Nama satuan</Label>
                        <Input
                            id="unit-name"
                            v-model="form.name"
                            placeholder="Dus"
                            autocomplete="off"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="app-form-field">
                        <Label for="unit-abbreviation" required
                            >Singkatan</Label
                        >
                        <Input
                            id="unit-abbreviation"
                            v-model="form.abbreviation"
                            placeholder="DUS"
                            autocomplete="off"
                        />
                        <InputError :message="form.errors.abbreviation" />
                    </div>
                </div>
                <div v-if="!unit?.is_base_unit" class="app-form-field">
                    <Label for="unit-conversion" required>Isi per satuan</Label>
                    <div class="relative">
                        <Input
                            id="unit-conversion"
                            v-model="form.conversion_quantity"
                            type="number"
                            min="0.0001"
                            step="0.0001"
                            class="pr-20"
                            :disabled="unit?.conversion_locked"
                        />
                        <span class="text-muted-foreground pointer-events-none absolute inset-y-0 right-4 flex items-center text-sm">{{ baseUnit }}</span>
                    </div>
                    <p v-if="unit?.conversion_locked" class="text-muted-foreground text-xs leading-5">
                        Isi tidak bisa diubah karena satuan ini sudah dipakai di transaksi atau stok. Tambahkan satuan baru bila isinya berubah.
                    </p>
                    <p v-else class="text-muted-foreground text-xs">
                        Jumlah satuan dasar di dalam satu satuan ini.
                    </p>
                    <InputError :message="form.errors.conversion_quantity" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="app-form-field">
                        <Label for="unit-price" required>Harga Jual</Label>
                        <CurrencyInput id="unit-price" v-model="form.price" />
                        <InputError :message="form.errors.price" />
                    </div>
                    <div class="app-form-field">
                        <Label for="unit-wholesale-price" required
                            >Harga Grosir</Label
                        >
                        <CurrencyInput
                            id="unit-wholesale-price"
                            v-model="form.price_wholesale"
                        />
                        <InputError :message="form.errors.price_wholesale" />
                    </div>
                </div>
                <div v-if="!unit" class="app-form-field">
                    <Label for="unit-barcode">Barcode</Label>
                    <Input
                        id="unit-barcode"
                        v-model="form.barcode"
                        class="font-mono"
                        inputmode="numeric"
                        autocomplete="off"
                        placeholder="Opsional"
                        @keydown.enter.prevent
                    />
                    <p class="text-muted-foreground text-xs">
                        Scan barcode di kemasan satuan ini. Barcode lain bisa
                        ditambahkan di tab Barcode.
                    </p>
                    <InputError :message="form.errors.barcode" />
                </div>
                <div class="grid gap-2">
                    <label
                        class="flex items-start gap-3 rounded-lg border p-3"
                        :class="
                            unit?.is_default_sale_unit
                                ? 'bg-muted/40'
                                : 'cursor-pointer'
                        "
                    >
                        <Checkbox
                            v-model="form.is_default_sale_unit"
                            class="mt-0.5"
                            :disabled="unit?.is_default_sale_unit"
                        />
                        <span>
                            <span class="block text-sm font-medium"
                                >Satuan Penjualan Utama</span
                            >
                            <span
                                class="text-muted-foreground mt-0.5 block text-xs leading-5"
                            >
                                {{
                                    unit?.is_default_sale_unit
                                        ? 'Pilih satuan lain sebagai satuan Penjualan Utama untuk memindahkannya.'
                                        : 'Buat sebagai satuan Penjualan Utama.'
                                }}
                            </span>
                        </span>
                    </label>
                    <label
                        class="flex items-start gap-3 rounded-lg border p-3"
                        :class="
                            unit?.is_default_purchase_unit
                                ? 'bg-muted/40'
                                : 'cursor-pointer'
                        "
                    >
                        <Checkbox
                            v-model="form.is_default_purchase_unit"
                            class="mt-0.5"
                            :disabled="unit?.is_default_purchase_unit"
                        />
                        <span>
                            <span class="block text-sm font-medium"
                                >Satuan Pembelian Utama</span
                            >
                            <span
                                class="text-muted-foreground mt-0.5 block text-xs leading-5"
                            >
                                {{
                                    unit?.is_default_purchase_unit
                                        ? 'Pilih satuan lain sebagai satuan Pembelian Utama untuk memindahkannya.'
                                        : 'Buat sebagai satuan Pembelian Utama.'
                                }}
                            </span>
                        </span>
                    </label>
                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3"
                    >
                        <Checkbox
                            v-model="form.allows_decimal_quantity"
                            class="mt-0.5"
                        />
                        <span>
                            <span class="block text-sm font-medium"
                                >Bisa dijual desimal</span
                            >
                            <span
                                class="text-muted-foreground mt-0.5 block text-xs leading-5"
                            >
                                Untuk barang timbang seperti beras. Kasir
                                memasukkan berat, misalnya 2,5.
                            </span>
                        </span>
                    </label>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Save class="size-4" />
                        {{ form.processing ? 'Menyimpan…' : 'Simpan Satuan' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
