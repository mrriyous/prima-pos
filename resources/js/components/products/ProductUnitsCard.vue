<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    EllipsisVertical,
    Pencil,
    Plus,
    ShoppingBag,
    Trash2,
    Truck,
} from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import ManageProductUnitModal from '@/components/modal/Products/ManageProductUnitModal.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { confirmDialog } from '@/composables/useConfirmDialog';
import type { ProductUnitRow } from '@/types';

const props = defineProps<{
    productId: number;
    baseUnit: string;
    units: ProductUnitRow[];
}>();

const dialogOpen = ref(false);
const editedUnit = ref<ProductUnitRow | null>(null);

const requestOptions = {
    preserveScroll: true,
    preserveState: true,
    only: ['product', 'units', 'barcodes'],
    onError: (errors: Record<string, string>) => {
        toast.error(Object.values(errors)[0] ?? 'Satuan belum dapat disimpan.');
    },
};

function openDialog(unit: ProductUnitRow | null): void {
    editedUnit.value = unit;
    dialogOpen.value = true;
}

function assignRole(
    unit: ProductUnitRow,
    role: 'is_default_sale_unit' | 'is_default_purchase_unit',
): void {
    router.put(
        `/products/${props.productId}/units/${unit.id}`,
        {
            name: unit.name,
            abbreviation: unit.abbreviation,
            conversion_quantity: unit.conversion_quantity,
            price: unit.price,
            [role]: true,
        },
        requestOptions,
    );
}

async function deleteUnit(unit: ProductUnitRow): Promise<void> {
    const confirmed = await confirmDialog({
        title: `Hapus satuan ${unit.name}?`,
        description:
            'Barcode milik satuan ini ikut dihapus. Riwayat transaksi tetap tersimpan.',
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;

    router.delete(
        `/products/${props.productId}/units/${unit.id}`,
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
                <h2 class="font-semibold">Satuan & Harga Jual</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Atur satuan dan harga jual untuk produk.
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="shrink-0"
                @click="openDialog(null)"
            >
                <Plus class="size-4" />Tambah Satuan
            </Button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-muted-foreground whitespace-nowrap">
                    <tr>
                        <th class="px-5 py-2.5 text-left">Satuan</th>
                        <th class="px-5 py-2.5 text-left">Isi</th>
                        <th class="px-5 py-2.5 text-right">Harga Jual</th>
                        <th class="px-5 py-2.5 text-left">Peran</th>
                        <th class="w-16 px-5 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="unit in units"
                        :key="unit.id"
                        class="hover:bg-muted/30 border-t"
                    >
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-medium">{{ unit.name }}</span>
                                <span
                                    class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                                    >{{ unit.abbreviation }}</span
                                >
                            </div>
                        </td>
                        <td
                            class="text-muted-foreground px-5 py-3 whitespace-nowrap"
                        >
                            {{ unit.conversion_label }}
                        </td>
                        <td
                            class="px-5 py-3 text-right font-semibold whitespace-nowrap"
                        >
                            {{ unit.price_label }}
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-if="unit.is_base_unit"
                                    class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-700"
                                >
                                    Satuan Dasar
                                </span>
                                <span
                                    v-if="unit.is_default_sale_unit"
                                    class="border-primary/30 bg-primary/10 text-primary rounded-md border px-2 py-0.5 text-[11px] font-medium"
                                >
                                    Penjualan Utama
                                </span>
                                <span
                                    v-if="unit.is_default_purchase_unit"
                                    class="rounded-md border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-700"
                                >
                                    Pembelian Utama
                                </span>
                            </div>
                        </td>
                        <td class="px-5 py-2">
                            <div class="flex justify-end">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            :aria-label="`Aksi untuk satuan ${unit.name}`"
                                            ><EllipsisVertical
                                        /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        class="w-56 rounded-lg"
                                    >
                                        <DropdownMenuItem
                                            class="cursor-pointer"
                                            @select="openDialog(unit)"
                                        >
                                            <Pencil />Edit
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="!unit.is_default_sale_unit"
                                            class="cursor-pointer"
                                            @select="
                                                assignRole(
                                                    unit,
                                                    'is_default_sale_unit',
                                                )
                                            "
                                        >
                                            <ShoppingBag />Jadikan Penjualan Utama
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="!unit.is_default_purchase_unit"
                                            class="cursor-pointer"
                                            @select="
                                                assignRole(
                                                    unit,
                                                    'is_default_purchase_unit',
                                                )
                                            "
                                        >
                                            <Truck />Jadikan Pembelian Utama
                                        </DropdownMenuItem>
                                        <template v-if="!unit.is_base_unit">
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                class="cursor-pointer"
                                                @select="deleteUnit(unit)"
                                            >
                                                <Trash2 />Hapus
                                            </DropdownMenuItem>
                                        </template>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ManageProductUnitModal
            v-model:open="dialogOpen"
            :product-id="productId"
            :base-unit="baseUnit"
            :unit="editedUnit"
        />
    </section>
</template>
