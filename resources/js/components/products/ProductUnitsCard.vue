<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    ChevronDown,
    ChevronUp,
    CircleDollarSign,
    CornerDownRight,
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
import ManageProductPriceModal from '@/components/modal/Products/ManageProductPriceModal.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { confirmDialog } from '@/composables/useConfirmDialog';
import type { ProductPriceHistory, ProductUnitRow } from '@/types';

const props = defineProps<{
    productId: number;
    baseUnit: string;
    units: ProductUnitRow[];
}>();

const dialogOpen = ref(false);
const editedUnit = ref<ProductUnitRow | null>(null);
const priceDialogOpen = ref(false);
const pricedUnit = ref<ProductUnitRow | null>(null);
const editedPrice = ref<ProductPriceHistory | null>(null);
const expandedPriceUnits = ref(new Set<number>());

const requestOptions = {
    preserveScroll: true,
    preserveState: true,
    only: ['product', 'units', 'barcodes'],
    onError: (errors: Record<string, string>) => {
        toast.error(
            Object.values(errors)[0] ?? 'Perubahan belum dapat disimpan.',
        );
    },
};

function openDialog(unit: ProductUnitRow | null): void {
    editedUnit.value = unit;
    dialogOpen.value = true;
}

function openPriceDialog(
    unit: ProductUnitRow,
    price: ProductPriceHistory | null = null,
): void {
    pricedUnit.value = unit;
    editedPrice.value = price;
    priceDialogOpen.value = true;
}

function additionalPriceRows(unit: ProductUnitRow): ProductPriceHistory[] {
    return unit.price_history.filter(
        (price) =>
            price.id !== unit.main_price_id &&
            (price.status === 'current' || price.status === 'scheduled'),
    );
}

function isPriceRowsExpanded(unitId: number): boolean {
    return expandedPriceUnits.value.has(unitId);
}

function togglePriceRows(unitId: number): void {
    if (expandedPriceUnits.value.has(unitId)) {
        expandedPriceUnits.value.delete(unitId);
        return;
    }

    expandedPriceUnits.value.add(unitId);
}

async function deletePrice(
    unit: ProductUnitRow,
    price: ProductPriceHistory,
): Promise<void> {
    const confirmed = await confirmDialog({
        title: 'Hapus harga?',
        description: price.delete_description,
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        variant: 'destructive',
    });
    if (!confirmed) return;

    router.delete(
        `/products/${props.productId}/units/${unit.id}/prices/${price.id}`,
        requestOptions,
    );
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
            price_wholesale: unit.price_wholesale,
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
                <h2 class="font-semibold">Satuan & Harga</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Atur Satuan dan Harga Jual untuk semua lokasi atau lokasi
                    tertentu.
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
            <table class="w-full min-w-262.5 table-fixed text-sm">
                <thead
                    class="bg-muted/50 text-muted-foreground whitespace-nowrap"
                >
                    <tr>
                        <th class="w-[14%] px-5 py-2.5 text-left">Satuan</th>
                        <th class="w-[8%] px-5 py-2.5 text-left">Isi</th>
                        <th class="w-[12%] px-5 py-2.5 text-right">
                            Harga Jual
                        </th>
                        <th class="w-[12%] px-5 py-2.5 text-right">
                            Harga Grosir
                        </th>
                        <th class="px-5 py-2.5 text-left">Tipe</th>
                        <th class="w-36 px-5 py-2.5 text-left">Diperbarui</th>
                        <th class="w-60 px-5 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="unit in units" :key="unit.id">
                        <tr class="bg-background border-t">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium">{{
                                        unit.name
                                    }}</span>
                                    <span
                                        class="bg-muted text-muted-foreground rounded-md px-1.5 py-0.5 text-[11px] font-semibold"
                                        >{{ unit.abbreviation }}</span
                                    >
                                </div>
                            </td>
                            <td
                                class="text-muted-foreground px-5 py-4 whitespace-nowrap"
                            >
                                {{ unit.conversion_label }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div
                                    class="flex items-center justify-end gap-2"
                                >
                                    <span class="font-semibold">{{
                                        unit.price_label
                                    }}</span>
                                </div>
                            </td>
                            <td
                                class="px-5 py-4 text-right font-semibold whitespace-nowrap"
                            >
                                {{ unit.price_wholesale_label }}
                            </td>
                            <td class="text-muted-foreground px-5 py-4">
                                {{ unit.type_label }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <p>{{ unit.price_updated_date ?? '—' }}</p>
                                <p
                                    v-if="unit.price_updated_time"
                                    class="text-muted-foreground text-xs"
                                >
                                    {{ unit.price_updated_time }}
                                </p>
                            </td>
                            <td class="px-5 py-2">
                                <div
                                    class="flex items-center justify-end gap-1"
                                >
                                    <Button
                                        v-if="
                                            additionalPriceRows(unit).length > 0
                                        "
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        :aria-expanded="
                                            isPriceRowsExpanded(unit.id)
                                        "
                                        @click="togglePriceRows(unit.id)"
                                    >
                                        <ChevronUp
                                            v-if="isPriceRowsExpanded(unit.id)"
                                        />
                                        <ChevronDown v-else />
                                        Harga lainnya
                                        <span
                                            class="bg-primary/10 text-primary rounded-full px-1.5 py-0.5 text-[11px] leading-none font-semibold tabular-nums"
                                            >{{
                                                additionalPriceRows(unit).length
                                            }}</span
                                        >
                                    </Button>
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
                                                @select="openPriceDialog(unit)"
                                            >
                                                <CircleDollarSign />Tambah harga
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="openDialog(unit)"
                                            >
                                                <Pencil />Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-if="
                                                    !unit.is_default_sale_unit
                                                "
                                                class="cursor-pointer"
                                                @select="
                                                    assignRole(
                                                        unit,
                                                        'is_default_sale_unit',
                                                    )
                                                "
                                            >
                                                <ShoppingBag />Jadikan Penjualan
                                                Utama
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-if="
                                                    !unit.is_default_purchase_unit
                                                "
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
                        <template
                            v-if="
                                additionalPriceRows(unit).length > 0 &&
                                isPriceRowsExpanded(unit.id)
                            "
                        >
                            <tr
                                class="bg-primary/5 border-primary/10 text-muted-foreground border-t text-xs"
                            >
                                <th
                                    colspan="2"
                                    class="border-primary border-l-2 py-2 pr-5 pl-11 text-left font-medium"
                                >
                                    Lokasi
                                </th>
                                <th class="px-5 py-2 text-right font-medium">
                                    Harga Jual
                                </th>
                                <th class="px-5 py-2 text-right font-medium">
                                    Harga Grosir
                                </th>
                                <th class="px-5 py-2 text-left font-medium">
                                    Periode
                                </th>
                                <th class="px-5 py-2 text-left font-medium">
                                    Diperbarui
                                </th>
                                <th></th>
                            </tr>
                            <tr
                                v-for="price in additionalPriceRows(unit)"
                                :key="price.id"
                                class="bg-primary/5 border-primary/10 border-t"
                            >
                                <td
                                    colspan="2"
                                    class="border-primary border-l-2 py-2.5 pr-5 pl-5"
                                >
                                    <div class="flex items-center gap-2">
                                        <CornerDownRight
                                            class="text-primary/60 size-4 shrink-0"
                                        />
                                        <span class="font-medium">{{
                                            price.scope_label
                                        }}</span>
                                    </div>
                                </td>
                                <td
                                    class="px-5 py-2.5 text-right font-medium whitespace-nowrap"
                                >
                                    {{ price.amount_label }}
                                </td>
                                <td
                                    class="px-5 py-2.5 text-right font-medium whitespace-nowrap"
                                >
                                    {{ price.amount_wholesale_label }}
                                </td>
                                <td class="text-muted-foreground px-5 py-2.5">
                                    <p>
                                        <template
                                            v-if="
                                                price.starts_at_label &&
                                                price.ends_at_label
                                            "
                                        >
                                            <strong
                                                class="text-foreground font-semibold whitespace-nowrap"
                                                >{{
                                                    price.starts_at_label
                                                }}</strong
                                            >
                                            -
                                            <strong
                                                class="text-foreground font-semibold whitespace-nowrap"
                                                >{{
                                                    price.ends_at_label
                                                }}</strong
                                            >
                                        </template>
                                        <template
                                            v-else-if="price.ends_at_label"
                                        >
                                            Sampai
                                            <strong
                                                class="text-foreground font-semibold whitespace-nowrap"
                                                >{{
                                                    price.ends_at_label
                                                }}</strong
                                            >
                                        </template>
                                        <template
                                            v-else-if="price.starts_at_label"
                                        >
                                            Mulai dari
                                            <strong
                                                class="text-foreground font-semibold whitespace-nowrap"
                                                >{{
                                                    price.starts_at_label
                                                }}</strong
                                            >
                                        </template>
                                        <template v-else>{{
                                            price.active_period
                                        }}</template>
                                    </p>
                                </td>
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <p>{{ price.updated_date ?? '—' }}</p>
                                    <p
                                        v-if="price.updated_time"
                                        class="text-muted-foreground text-xs"
                                    >
                                        {{ price.updated_time }}
                                    </p>
                                </td>
                                <td class="px-5 py-2 text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                :aria-label="`Aksi untuk harga ${price.scope_label}`"
                                            >
                                                <EllipsisVertical />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="end"
                                            class="w-52 rounded-lg"
                                        >
                                            <DropdownMenuItem
                                                class="cursor-pointer"
                                                @select="
                                                    openPriceDialog(unit, price)
                                                "
                                            >
                                                <Pencil />Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                class="cursor-pointer"
                                                @select="
                                                    deletePrice(unit, price)
                                                "
                                            >
                                                <Trash2 />Hapus
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>

        <ManageProductUnitModal
            v-model:open="dialogOpen"
            :product-id="productId"
            :base-unit="baseUnit"
            :unit="editedUnit"
        />
        <ManageProductPriceModal
            v-model:open="priceDialogOpen"
            :product-id="productId"
            :unit="pricedUnit"
            :price="editedPrice"
        />
    </section>
</template>
