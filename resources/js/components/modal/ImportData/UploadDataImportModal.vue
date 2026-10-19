<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import {
    Boxes,
    Check,
    Download,
    FileCheck2,
    FileSpreadsheet,
    PackagePlus,
    Upload,
} from "@lucide/vue";
import { computed, ref, watch } from "vue";
import CustomSelect from "@/components/form/CustomSelect.vue";
import InputError from "@/components/form/InputError.vue";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";

type ImportType = "products" | "opening_stock";
type Location = { id: number; name: string; code: string };

const props = defineProps<{ locations: Location[] }>();
const open = defineModel<boolean>("open", { default: false });

const form = useForm<{
    type: ImportType;
    location_id: string;
    file: File | null;
}>({
    type: "products",
    location_id: props.locations.length === 1 ? String(props.locations[0].id) : "",
    file: null,
});

const fileInput = ref<HTMLInputElement | null>(null);
const locationOptions = computed(() =>
    props.locations.map((location) => ({
        value: String(location.id),
        label: `${location.name} · ${location.code}`,
    })),
);
const openingStockTemplateUrl = computed(() =>
    form.location_id
        ? `/settings/import-data/templates/opening-stock?location_id=${form.location_id}`
        : "",
);
const formattedFileSize = computed(() => {
    if (!form.file) return "";
    const sizeInMb = form.file.size / 1024 / 1024;
    return sizeInMb >= 0.1
        ? `${sizeInMb.toFixed(1)} MB`
        : `${Math.max(1, Math.round(form.file.size / 1024))} KB`;
});

watch(
    () => form.type,
    () => {
        form.clearErrors();
        clearFile();
    },
);

watch(open, (isOpen) => {
    if (isOpen) return;
    form.clearErrors();
    form.reset();
    clearFile();
});

function clearFile(): void {
    form.file = null;
    if (fileInput.value) fileInput.value.value = "";
}

function chooseFile(): void {
    fileInput.value?.click();
}

function setFile(event: Event): void {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
    form.clearErrors("file");
}

function submit(): void {
    form.post("/settings/import-data", {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl"
        >
            <DialogHeader class="shrink-0 border-b px-6 py-4 pr-12 text-left">
                <DialogTitle>Upload data</DialogTitle>
                <DialogDescription>
                    Gunakan template upload data yang sudah disediakan.
                </DialogDescription>
            </DialogHeader>

            <form
                class="app-form-stack min-h-0 flex-1 overflow-y-auto px-6 py-5"
                @submit.prevent="submit"
            >
                <Label required>Pilih Tipe Import</Label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        class="focus-within:ring-primary/30 relative flex min-h-32 cursor-pointer items-center gap-4 rounded-xl border p-4 pl-14 transition-colors focus-within:ring-3"
                        :class="
                            form.type === 'opening_stock'
                                ? 'border-primary bg-primary/5 ring-primary/15 ring-1'
                                : 'hover:border-primary/40 hover:bg-muted/20'
                        "
                    >
                        <input
                            v-model="form.type"
                            class="sr-only"
                            type="radio"
                            name="import-type"
                            value="opening_stock"
                            required
                        />
                        <span
                            class="absolute top-4 left-4 flex size-6 items-center justify-center rounded-full border"
                            :class="
                                form.type === 'opening_stock'
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-muted-foreground/50 bg-background'
                            "
                            aria-hidden="true"
                        >
                            <Check v-if="form.type === 'opening_stock'" class="size-3.5" />
                        </span>
                        <span
                            class="flex size-12 shrink-0 items-center justify-center rounded-lg"
                            :class="
                                form.type === 'opening_stock'
                                    ? 'bg-primary/10 text-primary'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            <Boxes class="size-6" />
                        </span>
                        <span>
                            <span class="block font-medium">Stok Awal</span>
                            <span class="text-muted-foreground mt-1 block text-sm leading-5">
                                Membuat produk baru sekaligus mencatat jumlah awalnya.
                            </span>
                        </span>
                    </label>

                    <label
                        class="focus-within:ring-primary/30 relative flex min-h-32 cursor-pointer items-center gap-4 rounded-xl border p-4 pl-14 transition-colors focus-within:ring-3"
                        :class="
                            form.type === 'products'
                                ? 'border-primary bg-primary/5 ring-primary/15 ring-1'
                                : 'hover:border-primary/40 hover:bg-muted/20'
                        "
                    >
                        <input
                            v-model="form.type"
                            class="sr-only"
                            type="radio"
                            name="import-type"
                            value="products"
                            required
                        />
                        <span
                            class="absolute top-4 left-4 flex size-6 items-center justify-center rounded-full border"
                            :class="
                                form.type === 'products'
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-muted-foreground/50 bg-background'
                            "
                            aria-hidden="true"
                        >
                            <Check v-if="form.type === 'products'" class="size-3.5" />
                        </span>
                        <span
                            class="flex size-12 shrink-0 items-center justify-center rounded-lg"
                            :class="
                                form.type === 'products'
                                    ? 'bg-primary/10 text-primary'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            <PackagePlus class="size-6" />
                        </span>
                        <span>
                            <span class="block font-medium">Tambah produk baru</span>
                            <span class="text-muted-foreground mt-1 block text-sm leading-5">
                                Menambahkan produk baru ke katalog tanpa stok.
                            </span>
                        </span>
                    </label>
                </div>
                <InputError :message="form.errors.type" />

                <div v-if="form.type === 'opening_stock'" class="app-form-field">
                    <Label for="import-location" required>Lokasi Stok</Label>
                    <CustomSelect
                        id="import-location"
                        v-model="form.location_id"
                        :options="locationOptions"
                        placeholder="Pilih Lokasi"
                    />
                    <p class="text-muted-foreground text-xs">
                        Stok Awal dan Stock Receiving akan dicatat pada lokasi ini.
                    </p>
                    <InputError :message="form.errors.location_id" />
                </div>

                <section class="rounded-lg border p-4">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="max-w-lg">
                            <h3 class="font-medium">
                                {{
                                    form.type === "products"
                                        ? "Template Produk"
                                        : "Template Stok Awal"
                                }}
                            </h3>
                            <p class="text-muted-foreground mt-1 text-sm leading-5">
                                <template v-if="form.type === 'products'">
                                    Membuat produk, kategori, satuan, harga, dan barcode. Setiap SKU
                                    wajib memiliki satu satuan dengan isi 1 sebagai satuan utama.
                                </template>
                                <template v-else>
                                    Membuat produk sekaligus mencatat stok awal pada lokasi yang
                                    dipilih. Ulangi SKU pada baris berikutnya untuk menambahkan
                                    satuan lain dengan harga dan stoknya sendiri. Barcode boleh
                                    dikosongkan; gunakan QTY 0 jika baris hanya untuk mengatur
                                    satuan dan harganya.
                                </template>
                            </p>
                        </div>
                        <Button
                            v-if="form.type === 'opening_stock' && !openingStockTemplateUrl"
                            type="button"
                            variant="outline"
                            disabled
                        >
                            <Download />
                            Unduh template
                        </Button>
                        <Button v-else as-child type="button" variant="outline">
                            <a
                                :href="
                                    form.type === 'products'
                                        ? '/settings/import-data/templates/products'
                                        : openingStockTemplateUrl
                                "
                            >
                                <Download />
                                Unduh template
                            </a>
                        </Button>
                    </div>
                    <p
                        v-if="form.type === 'opening_stock' && !openingStockTemplateUrl"
                        class="text-muted-foreground mt-3 text-xs"
                    >
                        Pilih lokasi terlebih dahulu untuk mengunduh template stok awal.
                    </p>
                </section>

                <div class="app-form-field">
                    <Label required>File Excel</Label>
                    <input
                        ref="fileInput"
                        class="sr-only"
                        type="file"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        @change="setFile"
                    />
                    <div
                        class="flex flex-col items-center justify-center rounded-xl border border-dashed px-5 py-7 text-center"
                        :class="form.file ? 'border-primary/40 bg-primary/5' : 'bg-muted/10'"
                    >
                        <div
                            class="bg-primary/10 text-primary flex size-10 items-center justify-center rounded-lg"
                        >
                            <FileCheck2 v-if="form.file" />
                            <FileSpreadsheet v-else />
                        </div>
                        <p class="mt-3 max-w-full truncate text-sm font-medium">
                            {{ form.file?.name ?? "Pilih file yang sudah diisi" }}
                        </p>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ form.file ? formattedFileSize : "Format XLSX, maksimal 10 MB." }}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="mt-4"
                            @click="chooseFile"
                        >
                            {{ form.file ? "Ganti file" : "Pilih file" }}
                        </Button>
                    </div>
                    <InputError :message="form.errors.file" />
                </div>

                <DialogFooter
                    class="bg-card sticky bottom-0 z-10 -mx-6 -mb-5 shrink-0 gap-2 border-t px-6 py-4 pb-[max(1rem,env(safe-area-inset-bottom))]"
                >
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="open = false"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="form.processing || !form.file">
                        <Upload />
                        {{ form.processing ? "Mengunggah…" : "Upload dan proses" }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
