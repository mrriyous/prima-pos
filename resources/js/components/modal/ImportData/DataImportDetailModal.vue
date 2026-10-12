<script setup lang="ts">
import { CheckCircle2, Clock3, FileSpreadsheet, XCircle } from "@lucide/vue";
import { computed } from "vue";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";

type ImportStatus = "queued" | "processing" | "completed" | "failed";
type ImportRow = {
    id: number;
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

const props = defineProps<{ importItem: ImportRow | null }>();
const open = defineModel<boolean>("open", { default: false });

const statusIcon = computed(() => {
    if (props.importItem?.status === "completed") return CheckCircle2;
    if (props.importItem?.status === "failed") return XCircle;
    return Clock3;
});

const statusClass = computed(() => {
    if (props.importItem?.status === "completed") {
        return "border-emerald-200 bg-emerald-50 text-emerald-700";
    }
    if (props.importItem?.status === "failed") {
        return "border-red-200 bg-red-50 text-red-700";
    }
    return "border-amber-200 bg-amber-50 text-amber-800";
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <template v-if="importItem">
                <DialogHeader class="text-left">
                    <div class="flex items-start gap-3 pr-7">
                        <div
                            class="bg-primary/10 text-primary flex size-10 shrink-0 items-center justify-center rounded-lg"
                        >
                            <FileSpreadsheet />
                        </div>
                        <div class="min-w-0">
                            <DialogTitle class="break-all">{{ importItem.file_name }}</DialogTitle>
                            <DialogDescription class="mt-1">
                                Diupload oleh {{ importItem.created_by }} pada
                                {{ importItem.created_date_formatted }},
                                {{ importItem.created_time_formatted }}.
                            </DialogDescription>
                        </div>
                    </div>
                </DialogHeader>

                <dl class="grid overflow-hidden rounded-lg border sm:grid-cols-2">
                    <div class="border-b px-4 py-3 sm:border-r">
                        <dt class="text-muted-foreground text-xs">Jenis import</dt>
                        <dd class="mt-1 text-sm font-medium">{{ importItem.type_label }}</dd>
                    </div>
                    <div class="border-b px-4 py-3">
                        <dt class="text-muted-foreground text-xs">Lokasi</dt>
                        <dd class="mt-1 text-sm font-medium">
                            {{ importItem.location_name ?? "Semua lokasi" }}
                        </dd>
                    </div>
                    <div class="px-4 py-3 sm:border-r">
                        <dt class="text-muted-foreground text-xs">Status</dt>
                        <dd class="mt-1">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold"
                                :class="statusClass"
                            >
                                <component :is="statusIcon" class="size-3.5" />
                                {{ importItem.status_label }}
                            </span>
                        </dd>
                    </div>
                    <div class="px-4 py-3">
                        <dt class="text-muted-foreground text-xs">Hasil</dt>
                        <dd class="mt-1 text-sm font-medium">
                            <template v-if="importItem.status === 'completed'">
                                {{ importItem.success_count }} baris berhasil
                            </template>
                            <template v-else-if="importItem.status === 'failed'">
                                {{ importItem.failed_count }} kesalahan
                            </template>
                            <template v-else-if="importItem.total_rows">
                                {{ importItem.processed_rows }} dari
                                {{ importItem.total_rows }} baris
                            </template>
                            <template v-else>Belum ada hasil</template>
                        </dd>
                    </div>
                </dl>

                <section v-if="importItem.result_reference" class="rounded-lg border px-4 py-3">
                    <h3 class="text-muted-foreground text-xs">Referensi hasil</h3>
                    <p class="mt-1 text-sm font-medium">{{ importItem.result_reference }}</p>
                </section>

                <section
                    v-if="importItem.errors.length"
                    class="overflow-hidden rounded-lg border border-red-200"
                >
                    <div class="border-b border-red-200 bg-red-50 px-4 py-3">
                        <h3 class="font-medium text-red-800">Masalah yang ditemukan</h3>
                        <p class="mt-1 text-xs text-red-700">
                            Perbaiki data berikut pada file, lalu upload kembali sebagai import
                            baru.
                        </p>
                    </div>
                    <ol class="max-h-72 divide-y overflow-y-auto">
                        <li
                            v-for="(error, index) in importItem.errors"
                            :key="`${index}-${error}`"
                            class="flex gap-3 px-4 py-3 text-sm"
                        >
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-medium text-red-700"
                            >
                                {{ index + 1 }}
                            </span>
                            <span class="leading-5 text-red-800">{{ error }}</span>
                        </li>
                    </ol>
                </section>

                <section
                    v-else-if="importItem.status === 'completed'"
                    class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3"
                >
                    <p class="text-sm font-medium text-emerald-800">
                        Semua baris berhasil diproses tanpa kesalahan.
                    </p>
                </section>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="open = false">Tutup</Button>
                </DialogFooter>
            </template>
        </DialogContent>
    </Dialog>
</template>
