<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Barcode,
    EllipsisVertical,
    Pencil,
    Plus,
    Star,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import ManageProductBarcodeModal from '@/components/modal/Products/ManageProductBarcodeModal.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { confirmDialog } from '@/composables/useConfirmDialog';
import type { ProductBarcodeRow, ProductUnitRow } from '@/types';

const props = defineProps<{
    productId: number;
    units: ProductUnitRow[];
    barcodes: ProductBarcodeRow[];
}>();

const dialogOpen = ref(false);
const editedBarcode = ref<ProductBarcodeRow | null>(null);

const requestOptions = {
    preserveScroll: true,
    preserveState: true,
    only: ['units', 'barcodes'],
    onError: (errors: Record<string, string>) => {
        toast.error(Object.values(errors)[0] ?? 'Barcode belum dapat disimpan.');
    },
};

function openDialog(barcode: ProductBarcodeRow | null): void {
    editedBarcode.value = barcode;
    dialogOpen.value = true;
}

function makePrimary(barcode: ProductBarcodeRow): void {
    router.put(
        `/products/${props.productId}/barcodes/${barcode.id}`,
        {
            product_unit_id: barcode.product_unit_id,
            label: barcode.label,
            is_primary: true,
        },
        requestOptions,
    );
}

async function deleteBarcode(barcode: ProductBarcodeRow): Promise<void> {
    const confirmed = await confirmDialog({
        title: `Hapus barcode ${barcode.barcode}?`,
        description:
            'Barcode ini tidak bisa dipindai lagi di kasir. Riwayat transaksi tetap tersimpan.',
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;

    router.delete(
        `/products/${props.productId}/barcodes/${barcode.id}`,
        requestOptions,
    );
}
</script>

<template>
    <section class="app-card overflow-hidden">
        <div
            class="app-card-header flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
        >
            <div>
                <h2 class="font-semibold">Barcode</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Buat barcode untuk setiap satuan yang tersedia.
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="shrink-0"
                @click="openDialog(null)"
            >
                <Plus class="size-4" />Tambah barcode
            </Button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-muted-foreground whitespace-nowrap">
                    <tr>
                        <th class="px-5 py-2.5 text-left">Barcode</th>
                        <th class="px-5 py-2.5 text-left">Satuan</th>
                        <th class="px-5 py-2.5 text-left">Status</th>
                        <th class="w-16 px-5 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="barcode in barcodes"
                        :key="barcode.id"
                        class="hover:bg-muted/30 border-t"
                    >
                        <td class="px-5 py-3">
                            <span class="font-mono font-medium">{{
                                barcode.barcode
                            }}</span>
                            <span
                                v-if="barcode.label"
                                class="text-muted-foreground block text-xs"
                                >{{ barcode.label }}</span
                            >
                        </td>
                        <td class="px-5 py-3 whitespace-nowrap">
                            <div class="flex items-center gap-2">
                                <span>{{ barcode.unit_name }}</span>
                                <span
                                    class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                                    >{{ barcode.unit_abbreviation }}</span
                                >
                            </div>
                        </td>
                        <td class="px-5 py-3">
                            <span
                                v-if="barcode.is_primary"
                                class="border-primary/30 bg-primary/10 text-primary rounded-md border px-2 py-0.5 text-[11px] font-medium"
                                >Utama</span
                            >
                            <span v-else class="text-muted-foreground text-xs"
                                >Tambahan</span
                            >
                        </td>
                        <td class="px-5 py-2">
                            <div class="flex justify-end">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            :aria-label="`Aksi untuk barcode ${barcode.barcode}`"
                                            ><EllipsisVertical
                                        /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        class="w-48 rounded-lg"
                                    >
                                        <DropdownMenuItem
                                            v-if="!barcode.is_primary"
                                            class="cursor-pointer"
                                            @select="makePrimary(barcode)"
                                        >
                                            <Star />Jadikan utama
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            class="cursor-pointer"
                                            @select="openDialog(barcode)"
                                        >
                                            <Pencil />Edit
                                        </DropdownMenuItem>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            class="cursor-pointer"
                                            @select="deleteBarcode(barcode)"
                                        >
                                            <Trash2 />Hapus
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!barcodes.length">
                        <td
                            colspan="4"
                            class="text-muted-foreground px-5 py-12 text-center"
                        >
                            <Barcode class="mx-auto mb-3 size-8" />
                            Belum ada barcode. Produk tetap bisa dijual lewat
                            pencarian nama atau SKU.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ManageProductBarcodeModal
            v-model:open="dialogOpen"
            :product-id="productId"
            :barcode="editedBarcode"
            :units="units"
        />
    </section>
</template>
