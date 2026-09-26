<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronLeft,
    ChevronRight,
    Eye,
    History,
    LoaderCircle,
    PackageSearch,
    Printer,
    RotateCcw,
    Search,
    Tags,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import CustomSelect from '@/components/CustomSelect.vue';
import InputError from '@/components/InputError.vue';
import Code128Graphic from '@/components/label-printing/Code128Graphic.vue';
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
import { errorMessage, validationErrors } from '@/services/api';
import {
    createLabelBatch,
    reprintLabelBatch,
    type LabelOptions,
} from '@/services/api/labelPrinting';

type UnitRow = {
    id: number;
    product_id: number;
    product_name: string;
    sku: string;
    category: string | null;
    unit_name: string;
    unit_abbreviation: string;
    barcode: string | null;
    sale_price: number | null;
};
type SelectedUnit = UnitRow & { quantity: number };
type BatchItem = {
    product_id: number | null;
    product_unit_id: number | null;
    product_name: string;
    unit_name: string;
    unit_abbreviation: string;
    sku: string;
    barcode: string | null;
    sale_price: number;
    quantity: number;
};
type Batch = {
    id: number;
    batch_number: string;
    label_type: string;
    template: string;
    options: LabelOptions;
    item_count: number;
    total_labels: number;
    generated_at_label: string;
    created_by: { id: number; name: string } | null;
    reprint_of: { id: number; batch_number: string } | null;
    items: BatchItem[];
    print_url: string;
};
type LinkItem = { url: string | null; label: string; active: boolean };
type Paginator<T> = {
    data: T[];
    links: LinkItem[];
    from: number | null;
    to: number | null;
    total: number;
};
type Option = { value: string; label: string };
type LabelType = Option & { description: string };
type Template = Option & { width: number; height: number; page: string };

const props = defineProps<{
    units: Paginator<UnitRow>;
    history: Paginator<Batch>;
    filters: {
        search?: string;
        category?: string;
        history_search?: string;
        history_type?: string;
        unit?: number;
    };
    categories: Array<{ id: number; name: string; code: string }>;
    labelTypes: LabelType[];
    templates: Template[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Cetak label', href: '/label-printing' }],
    },
});

const activeView = ref<'new' | 'history'>('new');
const search = ref(props.filters.search ?? '');
const category = ref(props.filters.category ?? 'all');
const historySearch = ref(props.filters.history_search ?? '');
const historyType = ref(props.filters.history_type ?? 'all');
const labelType = ref('product_barcode');
const template = ref('thermal_40x30');
const options = reactive<LabelOptions>({
    show_name: true,
    show_price: true,
    show_unit: true,
    show_sku: true,
    show_barcode: true,
    show_barcode_number: true,
});
const selected = reactive<Record<number, SelectedUnit>>({});
const processing = ref(false);
const reprintingId = ref<number | null>(null);
const errors = ref<Record<string, string>>({});
const detailOpen = ref(false);
const selectedBatch = ref<Batch | null>(null);

const categoryOptions = computed<Option[]>(() => [
    { value: 'all', label: 'Semua kategori' },
    ...props.categories.map((item) => ({
        value: String(item.id),
        label: `${item.code} · ${item.name}`,
    })),
]);
const historyTypeOptions = computed<Option[]>(() => [
    { value: 'all', label: 'Semua jenis label' },
    ...props.labelTypes.map(({ value, label }) => ({ value, label })),
]);
const selectedItems = computed(() => Object.values(selected));
const totalLabels = computed(() =>
    selectedItems.value.reduce(
        (total, item) => total + Math.max(1, Number(item.quantity) || 1),
        0,
    ),
);
const previewItem = computed(() => selectedItems.value[0] ?? null);
const currentTemplate = computed(() =>
    props.templates.find((item) => item.value === template.value)!,
);
const showingBarcode = computed(
    () => labelType.value === 'product_barcode' && options.show_barcode,
);
const isSheetTemplate = computed(() => currentTemplate.value.page === 'a4');
const previewFrameStyle = computed(() => ({
    aspectRatio: `${currentTemplate.value.width} / ${currentTemplate.value.height}`,
    width: `min(100%, ${Math.round(currentTemplate.value.width * 6.5)}px)`,
}));
const previewType = computed(() => {
    if (showingBarcode.value) {
        return {
            name: isSheetTemplate.value ? 'text-[13px]' : 'text-[11px]',
            price: isSheetTemplate.value ? 'text-xl' : 'text-lg',
            caption: isSheetTemplate.value ? 'text-[9px]' : 'text-[8px]',
            sku: isSheetTemplate.value ? 'text-[10px]' : 'text-[9px]',
            barcode: isSheetTemplate.value ? 'h-11' : 'h-9',
        };
    }

    return {
        name: isSheetTemplate.value ? 'text-[17px]' : 'text-xl',
        price: isSheetTemplate.value ? 'text-[26px]' : 'text-4xl',
        caption: isSheetTemplate.value ? 'text-[9px]' : 'text-[10px]',
        sku: isSheetTemplate.value ? 'text-[10px]' : 'text-[9px]',
        barcode: 'h-9',
    };
});

watch(labelType, (value) => {
    if (value === 'product_barcode') {
        for (const item of selectedItems.value) {
            if (!item.barcode) delete selected[item.id];
        }
        Object.assign(options, {
            show_name: true,
            show_price: true,
            show_unit: true,
            show_sku: true,
            show_barcode: true,
            show_barcode_number: true,
        });
    } else if (value === 'shelf_price') {
        Object.assign(options, {
            show_name: true,
            show_price: true,
            show_unit: true,
            show_sku: true,
            show_barcode: false,
            show_barcode_number: false,
        });
    } else {
        Object.assign(options, {
            show_name: true,
            show_price: false,
            show_unit: true,
            show_sku: true,
            show_barcode: false,
            show_barcode_number: false,
        });
    }
});
watch(
    () => options.show_barcode,
    (shown) => {
        options.show_barcode_number = Boolean(
            shown && labelType.value === 'product_barcode',
        );
    },
);

function formatCurrency(value: number | null): string {
    if (value === null) {
        return '—';
    }

    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}
function typeLabel(value: string): string {
    return (
        props.labelTypes.find((item) => item.value === value)?.label ?? value
    );
}
function templateLabel(value: string): string {
    return props.templates.find((item) => item.value === value)?.label ?? value;
}
function unavailable(unit: UnitRow): boolean {
    return labelType.value === 'product_barcode' && !unit.barcode;
}
function toggleUnit(unit: UnitRow, checked: boolean): void {
    if (checked && !unavailable(unit))
        selected[unit.id] = { ...unit, quantity: 1 };
    else delete selected[unit.id];
}
function selectPage(): void {
    const selectable = props.units.data.filter((unit) => !unavailable(unit));
    const allSelected = selectable.every((unit) => selected[unit.id]);
    for (const unit of selectable) {
        if (allSelected) delete selected[unit.id];
        else if (!selected[unit.id])
            selected[unit.id] = { ...unit, quantity: 1 };
    }
}
function applyFilters(): void {
    router.get(
        '/label-printing',
        {
            search: search.value || undefined,
            category: category.value === 'all' ? undefined : category.value,
            history_search: historySearch.value || undefined,
            history_type:
                historyType.value === 'all' ? undefined : historyType.value,
        },
        { preserveState: true, replace: true },
    );
}
watch(category, () => applyFilters());
const printWindowName = 'prima-pos-label-print';
function preparePrintWindow(): Window | null {
    const target = window.open('about:blank', printWindowName);
    if (!target) return null;
    try {
        target.document.open();
        target.document.write(
            '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Menyiapkan label…</title></head><body style="font-family:Arial,Helvetica,sans-serif;padding:24px;color:#111827">Menyiapkan label…</body></html>',
        );
        target.document.close();
    } catch {
        /* The opener can still replace the location after the request. */
    }
    return target;
}
function openPrintWindow(url: string, target?: Window | null): boolean {
    if (target && !target.closed) {
        try {
            target.location.replace(url);
            target.focus();
            return true;
        } catch {
            try {
                target.close();
            } catch {
                /* Ignore a window the browser already detached. */
            }
        }
    }
    const opened = window.open(url, printWindowName);
    opened?.focus();
    return Boolean(opened);
}
function notifyPrintReady(url: string, opened: boolean): void {
    toast.success(
        opened
            ? 'Dokumen label siap dicetak.'
            : 'Dokumen label tersimpan. Buka cetak dari riwayat bila jendela diblokir.',
        {
            duration: 8000,
            action: {
                label: 'Buka cetak',
                onClick: () => {
                    window.open(url, printWindowName);
                },
            },
        },
    );
}
async function createBatch(): Promise<void> {
    if (!selectedItems.value.length) {
        errors.value = { items: 'Pilih setidaknya satu satuan produk.' };
        return;
    }
    const printWindow = preparePrintWindow();
    processing.value = true;
    errors.value = {};
    try {
        const batch = await createLabelBatch({
            label_type: labelType.value,
            template: template.value,
            options: {
                ...options,
                show_barcode_number:
                    showingBarcode.value && options.show_barcode_number,
            },
            items: selectedItems.value.map((item) => ({
                product_unit_id: item.id,
                quantity: Math.max(1, Number(item.quantity) || 1),
            })),
        });
        notifyPrintReady(
            batch.print_url,
            openPrintWindow(batch.print_url, printWindow),
        );
        router.reload({ only: ['history'] });
    } catch (error) {
        printWindow?.close();
        errors.value = validationErrors(error);
        if (!Object.keys(errors.value).length)
            toast.error(
                errorMessage(error, 'Dokumen label belum dapat dibuat.'),
            );
    } finally {
        processing.value = false;
    }
}
async function reprint(batch: Batch): Promise<void> {
    const printWindow = preparePrintWindow();
    reprintingId.value = batch.id;
    try {
        const copy = await reprintLabelBatch(batch.id);
        notifyPrintReady(
            copy.print_url,
            openPrintWindow(copy.print_url, printWindow),
        );
        detailOpen.value = false;
        router.reload({ only: ['history'] });
    } catch (error) {
        printWindow?.close();
        toast.error(errorMessage(error, 'Batch belum dapat dicetak ulang.'));
    } finally {
        reprintingId.value = null;
    }
}
function showDetails(batch: Batch): void {
    selectedBatch.value = batch;
    detailOpen.value = true;
}
function useAsNew(batch: Batch): void {
    for (const key of Object.keys(selected)) delete selected[Number(key)];
    for (const item of batch.items) {
        if (!item.product_unit_id) continue;
        selected[item.product_unit_id] = {
            id: item.product_unit_id,
            product_id: item.product_id ?? 0,
            product_name: item.product_name,
            sku: item.sku,
            category: null,
            unit_name: item.unit_name,
            unit_abbreviation: item.unit_abbreviation,
            barcode: item.barcode,
            sale_price: item.sale_price,
            quantity: item.quantity,
        };
    }
    labelType.value = batch.label_type;
    template.value = batch.template;
    Object.assign(options, {
        ...batch.options,
    });
    detailOpen.value = false;
    activeView.value = 'new';
}
function isPrevLink(label: string): boolean {
    return /previous|sebelumnya|«/i.test(label);
}
function isNextLink(label: string): boolean {
    return /next|selanjutnya|»/i.test(label);
}
</script>

<template>
    <Head title="Cetak label" />
    <main class="app-page">
        <header class="app-page-header">
            <h1 class="app-page-title">Cetak label</h1>
            <p class="text-muted-foreground">
                Susun batch label produk dan buka kembali riwayat cetak.
            </p>
        </header>

        <nav class="flex gap-1 border-b" aria-label="Bagian cetak label">
            <Button
                type="button"
                variant="ghost"
                class="rounded-none border-b-2 px-4"
                :class="
                    activeView === 'new'
                        ? 'border-primary text-primary'
                        : 'text-muted-foreground border-transparent'
                "
                @click="activeView = 'new'"
                ><Tags class="size-4" />Cetak baru</Button
            >
            <Button
                type="button"
                variant="ghost"
                class="rounded-none border-b-2 px-4"
                :class="
                    activeView === 'history'
                        ? 'border-primary text-primary'
                        : 'text-muted-foreground border-transparent'
                "
                @click="activeView = 'history'"
                ><History class="size-4" />Riwayat cetak</Button
            >
        </nav>

        <template v-if="activeView === 'new'">
            <section class="app-card p-5">
                <div
                    class="grid gap-4 lg:grid-cols-[minmax(180px,240px)_minmax(180px,240px)_1fr_auto] lg:items-end"
                >
                    <div class="app-form-field">
                        <Label for="label-type">Jenis label</Label>
                        <CustomSelect
                            id="label-type"
                            v-model="labelType"
                            :options="labelTypes"
                        />
                    </div>
                    <div class="app-form-field">
                        <Label for="label-category">Kategori</Label>
                        <CustomSelect
                            id="label-category"
                            v-model="category"
                            :options="categoryOptions"
                        />
                    </div>
                    <form class="app-form-field" @submit.prevent="applyFilters">
                        <Label for="label-search">Cari produk</Label>
                        <div class="relative">
                            <Search
                                class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                            />
                            <Input
                                id="label-search"
                                v-model="search"
                                class="pl-10"
                                placeholder="Nama, SKU, unit, atau barcode"
                            />
                        </div>
                    </form>
                    <div class="app-filter-actions">
                        <Button type="button" size="field" @click="applyFilters"
                            >Cari</Button
                        >
                    </div>
                </div>
            </section>

            <div class="grid min-w-0 gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                <section class="app-card min-w-0 overflow-hidden">
                    <div class="app-card-header flex items-center justify-between gap-4">
                        <div>
                            <h2 class="font-semibold">
                                Pilih produk dan satuan
                            </h2>
                            <p class="text-muted-foreground mt-1 text-sm">
                                {{ units.total }} satuan tersedia
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="selectPage"
                        >
                            Pilih halaman ini
                        </Button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-180 text-sm">
                            <thead class="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th class="w-12 px-5 py-3"></th>
                                    <th class="px-3 py-3 text-left">Produk</th>
                                    <th class="px-3 py-3 text-left">Satuan</th>
                                    <th class="px-3 py-3 text-left">Barcode</th>
                                    <th class="px-3 py-3 text-right">Harga</th>
                                    <th class="w-28 px-5 py-3 text-right">
                                        Jumlah
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="unit in units.data"
                                    :key="unit.id"
                                    class="border-t"
                                    :class="
                                        selected[unit.id]
                                            ? 'bg-primary/5'
                                            : 'hover:bg-muted/30'
                                    "
                                >
                                    <td class="px-5 py-3 align-center">
                                        <Checkbox
                                            :model-value="
                                                Boolean(selected[unit.id])
                                            "
                                            :disabled="unavailable(unit)"
                                            :aria-label="`Pilih ${unit.product_name} ${unit.unit_name}`"
                                            @update:model-value="
                                                toggleUnit(
                                                    unit,
                                                    Boolean($event),
                                                )
                                            "
                                        />
                                    </td>
                                    <td class="px-3 py-3 align-top">
                                        <p class="font-semibold">
                                            {{ unit.product_name }}
                                        </p>
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ unit.sku
                                            }}<template v-if="unit.category">
                                                · {{ unit.category }}</template
                                            >
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 align-top">
                                        <p class="font-medium">
                                            {{ unit.unit_name }}
                                        </p>
                                        <p
                                            class="text-muted-foreground text-xs"
                                        >
                                            {{ unit.unit_abbreviation }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 align-top">
                                        <span
                                            v-if="unit.barcode"
                                            class="font-medium"
                                            >{{ unit.barcode }}</span
                                        >
                                        <div v-else class="text-amber-700">
                                            <span
                                                class="inline-flex items-center gap-1"
                                                ><AlertTriangle
                                                    class="size-3.5"
                                                />Belum tersedia</span
                                            >
                                            <Link
                                                :href="`/products/${unit.product_id}/edit`"
                                                class="text-primary mt-1 block text-xs font-medium hover:underline"
                                                >Edit produk</Link
                                            >
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 text-right align-top">
                                        {{ formatCurrency(unit.sale_price) }}
                                    </td>
                                    <td class="px-5 py-3 align-top">
                                        <Input
                                            v-if="selected[unit.id]"
                                            v-model.number="
                                                selected[unit.id].quantity
                                            "
                                            type="number"
                                            min="1"
                                            max="500"
                                            aria-label="Jumlah label"
                                            class="h-9 text-right"
                                        />
                                        <span
                                            v-else
                                            class="text-muted-foreground block pt-2 text-right"
                                            >—</span
                                        >
                                    </td>
                                </tr>
                                <tr v-if="!units.data.length">
                                    <td
                                        colspan="6"
                                        class="text-muted-foreground px-5 py-16 text-center"
                                    >
                                        <PackageSearch
                                            class="mx-auto mb-3 size-8"
                                        />Produk tidak ditemukan
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        v-if="units.links.length > 3"
                        class="flex items-center justify-between border-t px-5 py-4"
                    >
                        <p class="text-muted-foreground text-sm">
                            Menampilkan {{ units.from }}–{{ units.to }} dari
                            {{ units.total }}
                        </p>
                        <div class="flex gap-1">
                            <Button
                                v-for="link in units.links"
                                :key="link.label"
                                as-child
                                variant="outline"
                                size="icon"
                                :class="
                                    link.active && 'border-primary text-primary'
                                "
                            >
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-state
                                    preserve-scroll
                                >
                                    <ChevronLeft
                                        v-if="isPrevLink(link.label)"
                                        class="size-4"
                                    />
                                    <ChevronRight
                                        v-else-if="isNextLink(link.label)"
                                        class="size-4"
                                    />
                                    <span v-else v-html="link.label"></span>
                                </Link>
                            </Button>
                        </div>
                    </div>
                </section>

                <aside
                    class="app-card h-fit overflow-hidden xl:sticky xl:top-6"
                >
                    <div class="app-card-header">
                        <h2 class="font-semibold">Batch cetak</h2>
                        <p class="text-muted-foreground mt-1 text-sm">
                            {{ selectedItems.length }} satuan ·
                            {{ totalLabels }} label
                        </p>
                    </div>
                    <div class="app-card-body app-form-stack">
                        <div class="app-form-field">
                            <Label for="label-template">Template</Label>
                            <CustomSelect
                                id="label-template"
                                v-model="template"
                                :options="templates"
                            />
                        </div>

                        <fieldset class="space-y-3">
                            <legend class="text-sm font-medium">
                                Isi label
                            </legend>
                            <label class="flex items-center gap-2 text-sm"
                                ><Checkbox v-model="options.show_name" />Nama
                                produk</label
                            >
                            <label class="flex items-center gap-2 text-sm"
                                ><Checkbox v-model="options.show_price" />Harga
                                jual</label
                            >
                            <label class="flex items-center gap-2 text-sm"
                                ><Checkbox
                                    v-model="options.show_unit"
                                />Satuan singkat</label
                            >
                            <label class="flex items-center gap-2 text-sm"
                                ><Checkbox
                                    v-model="options.show_sku"
                                />SKU</label
                            >
                            <label
                                v-if="labelType === 'product_barcode'"
                                class="flex items-center gap-2 text-sm"
                                ><Checkbox
                                    v-model="options.show_barcode"
                                />Barcode</label
                            >
                            <label
                                v-if="
                                    labelType === 'product_barcode' &&
                                    options.show_barcode
                                "
                                class="flex items-center gap-2 text-sm"
                                ><Checkbox
                                    v-model="options.show_barcode_number"
                                />Nomor barcode</label
                            >
                        </fieldset>

                        <div>
                            <p class="mb-2 text-sm font-medium">Preview</p>
                            <div
                                class="bg-muted flex min-h-52 items-center justify-center rounded-lg border p-4"
                            >
                                <div
                                    class="flex min-h-0 flex-col overflow-hidden rounded-xl border bg-white p-2.5 text-left text-black shadow-sm sm:p-3"
                                    :style="previewFrameStyle"
                                >
                                    <template v-if="previewItem">
                                        <div
                                            v-if="
                                                options.show_name ||
                                                options.show_unit
                                            "
                                            class="flex shrink-0 items-start justify-between gap-2"
                                        >
                                            <p
                                                v-if="options.show_name"
                                                class="line-clamp-2 min-w-0 leading-tight font-extrabold"
                                                :class="previewType.name"
                                            >
                                                {{ previewItem.product_name }}
                                            </p>
                                            <span
                                                v-if="options.show_unit"
                                                class="bg-primary/15 text-primary shrink-0 rounded px-1 py-px text-[8px] leading-none font-semibold"
                                                >{{
                                                    previewItem.unit_abbreviation
                                                }}</span
                                            >
                                        </div>
                                        <div
                                            v-if="options.show_price"
                                            class="mt-1 min-h-0 overflow-hidden"
                                            :class="
                                                showingBarcode
                                                    ? 'shrink-0'
                                                    : 'flex flex-1 flex-col justify-center'
                                            "
                                        >
                                            <p
                                                v-if="!showingBarcode"
                                                class="text-muted-foreground mb-0.5 font-semibold tracking-[0.14em] uppercase"
                                                :class="previewType.caption"
                                            >
                                                Harga
                                            </p>
                                            <p
                                                class="leading-none font-extrabold tracking-tight"
                                                :class="previewType.price"
                                            >
                                                {{
                                                    formatCurrency(
                                                        previewItem.sale_price,
                                                    )
                                                }}
                                            </p>
                                        </div>
                                        <div
                                            v-if="
                                                showingBarcode &&
                                                previewItem.barcode
                                            "
                                            class="mt-1.5 flex min-h-0 flex-1 flex-col justify-center overflow-hidden"
                                        >
                                            <Code128Graphic
                                                :value="previewItem.barcode"
                                                class="w-full"
                                                :class="previewType.barcode"
                                            />
                                            <p
                                                v-if="
                                                    options.show_barcode_number
                                                "
                                                class="mt-0.5 truncate text-center font-semibold tracking-widest"
                                                :class="previewType.sku"
                                            >
                                                {{ previewItem.barcode }}
                                            </p>
                                        </div>
                                        <div
                                            v-if="options.show_sku"
                                            class="mt-auto shrink-0 border-t pt-1"
                                        >
                                            <p
                                                class="text-muted-foreground font-semibold tracking-[0.12em] uppercase"
                                                :class="previewType.caption"
                                            >
                                                SKU
                                            </p>
                                            <p
                                                class="truncate font-semibold"
                                                :class="previewType.sku"
                                            >
                                                {{ previewItem.sku }}
                                            </p>
                                        </div>
                                    </template>
                                    <p
                                        v-else
                                        class="text-muted-foreground self-center text-xs"
                                    >
                                        Pilih produk untuk melihat preview.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <InputError :message="errors.items" />
                        <Button
                            type="button"
                            :disabled="processing || !selectedItems.length"
                            @click="createBatch"
                        >
                            <LoaderCircle
                                v-if="processing"
                                class="size-4 animate-spin"
                            />
                            <Printer v-else class="size-4" />
                            {{
                                processing
                                    ? 'Membuat…'
                                    : `Buat ${totalLabels} label`
                            }}
                        </Button>
                    </div>
                </aside>
            </div>
        </template>

        <template v-else>
            <section class="app-card p-5">
                <form
                    class="grid gap-4 md:grid-cols-[minmax(240px,1fr)_240px_auto] md:items-end"
                    @submit.prevent="applyFilters"
                >
                    <div class="app-form-field">
                        <Label for="history-search">Cari riwayat</Label>
                        <div class="relative">
                            <Search
                                class="text-muted-foreground absolute top-1/2 left-4 size-4 -translate-y-1/2"
                            />
                            <Input
                                id="history-search"
                                v-model="historySearch"
                                class="pl-10"
                                placeholder="Nomor batch, produk, SKU, atau barcode"
                            />
                        </div>
                    </div>
                    <div class="app-form-field">
                        <Label for="history-type">Jenis label</Label>
                        <CustomSelect
                            id="history-type"
                            v-model="historyType"
                            :options="historyTypeOptions"
                        />
                    </div>
                    <div class="app-filter-actions">
                        <Button type="submit" size="field">Cari</Button>
                    </div>
                </form>
            </section>

            <section class="app-card overflow-hidden">
                <div class="app-card-header">
                    <h2 class="font-semibold">Riwayat cetak</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        {{ history.total }} batch tersimpan
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-205 text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-5 py-3 text-left">Batch</th>
                                <th class="px-5 py-3 text-left">Jenis</th>
                                <th class="px-5 py-3 text-left">Dibuat oleh</th>
                                <th class="px-5 py-3 text-left">Isi batch</th>
                                <th class="px-5 py-3 text-right">Label</th>
                                <th class="w-36 px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="batch in history.data"
                                :key="batch.id"
                                class="hover:bg-muted/30 border-t"
                            >
                                <td class="px-5 py-4">
                                    <p class="font-semibold">
                                        {{ batch.batch_number }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ batch.generated_at_label }}
                                    </p>
                                    <p
                                        v-if="batch.reprint_of"
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        Cetak ulang
                                        {{ batch.reprint_of.batch_number }}
                                    </p>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-medium">
                                        {{ typeLabel(batch.label_type) }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ templateLabel(batch.template) }}
                                    </p>
                                </td>
                                <td class="px-5 py-4">
                                    {{
                                        batch.created_by?.name ??
                                        'Pengguna dihapus'
                                    }}
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-medium">
                                        {{
                                            batch.items[0]?.product_name ?? '—'
                                        }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{
                                            batch.item_count > 1
                                                ? `+ ${batch.item_count - 1} satuan lainnya`
                                                : batch.items[0]?.unit_name
                                        }}
                                    </p>
                                </td>
                                <td class="px-5 py-4 text-right font-semibold">
                                    {{ batch.total_labels }}
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="`Rincian ${batch.batch_number}`"
                                            @click="showDetails(batch)"
                                            ><Eye class="size-4"
                                        /></Button>
                                        <Button
                                            as-child
                                            variant="ghost"
                                            size="icon"
                                        >
                                            <a
                                                :href="batch.print_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                :aria-label="`Cetak ${batch.batch_number}`"
                                                ><Printer class="size-4"
                                            /></a>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            :disabled="
                                                reprintingId === batch.id
                                            "
                                            :aria-label="`Cetak ulang ${batch.batch_number}`"
                                            @click="reprint(batch)"
                                        >
                                            <LoaderCircle
                                                v-if="reprintingId === batch.id"
                                                class="size-4 animate-spin"
                                            /><RotateCcw
                                                v-else
                                                class="size-4"
                                            />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!history.data.length">
                                <td
                                    colspan="6"
                                    class="text-muted-foreground px-5 py-16 text-center"
                                >
                                    <History class="mx-auto mb-3 size-8" />Belum
                                    ada riwayat cetak
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-if="history.links.length > 3"
                    class="flex items-center justify-between border-t px-5 py-4"
                >
                    <p class="text-muted-foreground text-sm">
                        Menampilkan {{ history.from }}–{{ history.to }} dari
                        {{ history.total }}
                    </p>
                    <div class="flex gap-1">
                        <Button
                            v-for="link in history.links"
                            :key="link.label"
                            as-child
                            variant="outline"
                            size="icon"
                            :class="
                                link.active && 'border-primary text-primary'
                            "
                        >
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                preserve-state
                                preserve-scroll
                            >
                                <ChevronLeft
                                    v-if="isPrevLink(link.label)"
                                    class="size-4"
                                />
                                <ChevronRight
                                    v-else-if="isNextLink(link.label)"
                                    class="size-4"
                                />
                                <span v-else v-html="link.label"></span>
                            </Link>
                        </Button>
                    </div>
                </div>
            </section>
        </template>

        <Dialog v-model:open="detailOpen">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ selectedBatch?.batch_number }}</DialogTitle>
                    <DialogDescription v-if="selectedBatch">
                        {{ typeLabel(selectedBatch.label_type) }} ·
                        {{ templateLabel(selectedBatch.template) }} ·
                        {{ selectedBatch.generated_at_label }}
                    </DialogDescription>
                </DialogHeader>
                <div
                    v-if="selectedBatch"
                    class="overflow-hidden rounded-lg border"
                >
                    <table class="w-full text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 text-left">Produk</th>
                                <th class="px-4 py-3 text-left">Barcode</th>
                                <th class="px-4 py-3 text-right">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in selectedBatch.items"
                                :key="`${item.product_unit_id}-${item.barcode}`"
                                class="border-t"
                            >
                                <td class="px-4 py-3">
                                    <p class="font-medium">
                                        {{ item.product_name }}
                                    </p>
                                    <p class="text-muted-foreground text-xs">
                                        {{ item.unit_name }} · {{ item.sku }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    {{ item.barcode ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold">
                                    {{ item.quantity }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <DialogFooter
                    v-if="selectedBatch"
                    class="gap-2 sm:justify-between"
                >
                    <Button
                        type="button"
                        variant="outline"
                        @click="useAsNew(selectedBatch)"
                        ><Tags class="size-4" />Gunakan sebagai batch
                        baru</Button
                    >
                    <div class="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="reprintingId === selectedBatch.id"
                            @click="reprint(selectedBatch)"
                        >
                            <LoaderCircle
                                v-if="reprintingId === selectedBatch.id"
                                class="size-4 animate-spin"
                            /><RotateCcw v-else class="size-4" />Cetak ulang
                        </Button>
                        <Button as-child>
                            <a
                                :href="selectedBatch.print_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                ><Printer class="size-4" />Cetak</a
                            >
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </main>
</template>
