<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import {
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock3,
    Eye,
    FileSpreadsheet,
    Upload,
    XCircle,
} from "@lucide/vue";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import Heading from "@/components/layout/Heading.vue";
import DataImportDetailModal from "@/components/modal/ImportData/DataImportDetailModal.vue";
import UploadDataImportModal from "@/components/modal/ImportData/UploadDataImportModal.vue";
import { Button } from "@/components/ui/button";

type ImportType = "products" | "opening_stock";
type ImportStatus = "queued" | "processing" | "completed" | "failed";
type ImportRow = {
    id: number;
    type: ImportType;
    type_label: string;
    status: ImportStatus;
    status_label: string;
    file_name: string;
    location_name: string | null;
    total_rows: number;
    processed_rows: number;
    success_count: number;
    failed_count: number;
    errors: string[];
    result_reference: string | null;
    created_by: string;
    created_date_formatted: string;
    created_time_formatted: string;
};
type LinkItem = { url: string | null; label: string; active: boolean };
type Location = { id: number; name: string; code: string };

const props = defineProps<{
    imports: {
        data: ImportRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    locations: Location[];
}>();

const uploadOpen = ref(false);
const detailOpen = ref(false);
const selectedImportId = ref<number | null>(null);
const selectedImport = computed(
    () => props.imports.data.find((item) => item.id === selectedImportId.value) ?? null,
);
const hasActiveImport = computed(() =>
    props.imports.data.some((item) => ["queued", "processing"].includes(item.status)),
);

function showDetail(item: ImportRow): void {
    selectedImportId.value = item.id;
    detailOpen.value = true;
}

function statusClass(status: ImportStatus): string {
    if (status === "completed") return "border-emerald-200 bg-emerald-50 text-emerald-700";
    if (status === "failed") return "border-red-200 bg-red-50 text-red-700";
    return "border-amber-200 bg-amber-50 text-amber-800";
}

function statusIcon(status: ImportStatus) {
    if (status === "completed") return CheckCircle2;
    if (status === "failed") return XCircle;
    return Clock3;
}

let refreshTimer: number | null = null;
function scheduleRefresh(): void {
    if (refreshTimer !== null) window.clearInterval(refreshTimer);
    if (!hasActiveImport.value) return;
    refreshTimer = window.setInterval(() => router.reload({ only: ["imports"] }), 3000);
}

onMounted(scheduleRefresh);
watch(hasActiveImport, scheduleRefresh);
onUnmounted(() => {
    if (refreshTimer !== null) window.clearInterval(refreshTimer);
});

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Pengaturan", href: "/settings" },
            { title: "Import Data", href: "/settings/import-data" },
        ],
    },
});
</script>

<template>
    <Head title="Import Data" />

    <h1 class="sr-only">Import Data</h1>

    <div class="space-y-6">
        <div class="app-page-header flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <Heading
                variant="small"
                title="Import Data"
                description="Pantau import produk dan stok awal yang diproses di background."
            />
            <Button type="button" @click="uploadOpen = true">
                <Upload />
                Upload data
            </Button>
        </div>

        <section class="app-card overflow-hidden">
            <div class="app-card-body border-b">
                <h2 class="font-semibold">Riwayat Import</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Buka detail untuk melihat hasil, referensi, atau masalah yang perlu diperbaiki.
                    Status aktif diperbarui otomatis.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1040px] text-sm">
                    <thead class="bg-muted/40 text-muted-foreground text-left">
                        <tr>
                            <th class="px-5 py-3 font-medium">File</th>
                            <th class="px-5 py-3 font-medium">Tipe Import</th>
                            <th class="px-5 py-3 font-medium">Lokasi</th>
                            <th class="px-5 py-3 text-right font-medium">Hasil</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium">Diupload oleh</th>
                            <th class="px-5 py-3 font-medium">Diupload pada</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in imports.data" :key="item.id" class="border-t align-top">
                            <td class="px-5 py-4">
                                <p class="max-w-[260px] font-medium break-all">
                                    {{ item.file_name }}
                                </p>
                            </td>
                            <td class="px-5 py-4">{{ item.type_label }}</td>
                            <td class="px-5 py-4">
                                {{ item.location_name ?? "Semua lokasi" }}
                            </td>
                            <td class="px-5 py-4 text-right tabular-nums">
                                <template v-if="item.status === 'completed'">
                                    {{ item.success_count }} baris
                                    <p
                                        v-if="item.result_reference"
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ item.result_reference }}
                                    </p>
                                </template>
                                <template v-else-if="item.status === 'failed'">
                                    {{ item.failed_count }} kesalahan
                                </template>
                                <template v-else>—</template>
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                    :class="statusClass(item.status)"
                                >
                                    <component :is="statusIcon(item.status)" class="size-3.5" />
                                    {{ item.status_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">{{ item.created_by }}</td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <p>{{ item.created_date_formatted }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ item.created_time_formatted }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="showDetail(item)"
                                >
                                    <Eye />
                                    Lihat detail
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!imports.data.length">
                            <td colspan="8" class="px-5 py-16 text-center">
                                <FileSpreadsheet class="text-muted-foreground mx-auto size-8" />
                                <h3 class="mt-3 font-semibold">Belum ada import</h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Upload file pertama untuk mulai membuat riwayat import.
                                </p>
                                <Button type="button" class="mt-4" @click="uploadOpen = true">
                                    <Upload />
                                    Upload data
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="imports.total" class="flex items-center justify-between border-t px-5 py-3">
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ imports.from }}–{{ imports.to }} dari {{ imports.total }} import
                </p>
                <div v-if="imports.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in imports.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft v-if="link.label.includes('Previous')" class="size-4" />
                            <ChevronRight v-else-if="link.label.includes('Next')" class="size-4" />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft v-if="link.label.includes('Previous')" class="size-4" />
                            <ChevronRight v-else class="size-4" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>

        <UploadDataImportModal v-model:open="uploadOpen" :locations="locations" />
        <DataImportDetailModal v-model:open="detailOpen" :import-item="selectedImport" />
    </div>
</template>
