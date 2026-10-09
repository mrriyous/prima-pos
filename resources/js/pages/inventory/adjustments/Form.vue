<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { ref, watch } from 'vue';
import CustomSelect from '@/components/form/CustomSelect.vue';
import ProductSearchCombobox from '@/components/products/ProductSearchCombobox.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { InventoryProductOption } from '@/services/api/inventory';

const props = defineProps<{
    reasonOptions: Array<{ value: string; label: string }>;
}>();
const selected = ref<InventoryProductOption | null>(null);
type Line = {
    product: InventoryProductOption;
    product_id: number;
    product_unit_id: string;
    quantity: string;
};
const form = useForm<{ reason: string; notes: string; items: Line[] }>({
    reason: props.reasonOptions[0]?.value ?? '',
    notes: '',
    items: [],
});

watch(selected, (product) => {
    if (!product) return;
    const unit =
        product.units.find((item) => item.is_base_unit) ?? product.units[0];
    if (
        unit &&
        !form.items.some(
            (item) =>
                item.product_id === product.id &&
                item.product_unit_id === String(unit.id),
        )
    ) {
        form.items.push({
            product,
            product_id: product.id,
            product_unit_id: String(unit.id),
            quantity: '',
        });
    }
    selected.value = null;
});
const unitOptions = (line: Line) =>
    line.product.units.map((unit) => ({
        value: String(unit.id),
        label: `${unit.name} (${unit.abbreviation})`,
    }));
function submit(): void {
    form.transform((data) => ({
        ...data,
        items: data.items.map((item) => ({
            product_id: item.product_id,
            product_unit_id: Number(item.product_unit_id),
            quantity: Number(item.quantity),
        })),
    })).post('/inventory/adjustments');
}
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Inventory', href: '/inventory' },
            { title: 'Penyesuaian Stok', href: '/inventory/adjustments' },
            { title: 'Buat', href: '/inventory/adjustments/create' },
        ],
    },
});
</script>

<template>
    <Head title="Buat Penyesuaian Stok" />
    <main class="app-page max-w-5xl">
        <header class="app-page-header">
            <h1 class="app-page-title">Buat Penyesuaian Stok</h1>
            <p class="text-muted-foreground mt-2">
                Gunakan angka positif untuk menambah dan angka negatif untuk
                mengurangi stok.
            </p>
        </header>
        <form class="space-y-5" @submit.prevent="submit">
            <section class="app-card grid gap-5 p-5 md:grid-cols-2">
                <div>
                    <Label for="reason" required>Alasan</Label
                    ><CustomSelect
                        id="reason"
                        v-model="form.reason"
                        :options="reasonOptions"
                        class="mt-2"
                    />
                    <p
                        v-if="form.errors.reason"
                        class="text-destructive mt-1 text-sm"
                    >
                        {{ form.errors.reason }}
                    </p>
                </div>
                <div>
                    <Label for="notes">Catatan</Label
                    ><Input
                        id="notes"
                        v-model="form.notes"
                        class="mt-2"
                        placeholder="Catatan tambahan (opsional)"
                    />
                </div>
            </section>
            <section class="app-card p-5">
                <div class="mb-4">
                    <Label>Tambah produk</Label
                    ><ProductSearchCombobox v-model="selected" class="mt-2" />
                </div>
                <div class="space-y-3">
                    <div
                        v-for="(line, index) in form.items"
                        :key="`${line.product_id}-${index}`"
                        class="grid items-end gap-3 rounded-lg border p-4 md:grid-cols-[1fr_220px_180px_auto]"
                    >
                        <div>
                            <p class="font-medium">{{ line.product.name }}</p>
                            <p class="text-muted-foreground text-sm">
                                {{ line.product.sku }} · Stok
                                {{ line.product.stock }} {{ line.product.unit }}
                            </p>
                        </div>
                        <div>
                            <Label :for="`unit-${index}`">Satuan</Label
                            ><CustomSelect
                                :id="`unit-${index}`"
                                v-model="line.product_unit_id"
                                :options="unitOptions(line)"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label :for="`qty-${index}`">Jumlah (+ / −)</Label
                            ><Input
                                :id="`qty-${index}`"
                                v-model="line.quantity"
                                type="number"
                                step="0.0001"
                                class="mt-1"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Hapus produk"
                            @click="form.items.splice(index, 1)"
                            ><Trash2 class="size-4"
                        /></Button>
                    </div>
                    <div
                        v-if="!form.items.length"
                        class="text-muted-foreground rounded-lg border border-dashed py-10 text-center"
                    >
                        Cari dan tambahkan minimal satu produk.
                    </div>
                </div>
                <p
                    v-if="form.errors.items"
                    class="text-destructive mt-2 text-sm"
                >
                    {{ form.errors.items }}
                </p>
            </section>
            <div class="flex justify-end gap-2">
                <Button variant="outline" as-child
                    ><Link href="/inventory/adjustments">Batal</Link></Button
                ><Button
                    type="submit"
                    :disabled="form.processing || !form.items.length"
                    ><Plus class="size-4" />Simpan Penyesuaian</Button
                >
            </div>
        </form>
    </main>
</template>
