<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    DatabaseBackup,
    Download,
    ShieldAlert,
} from '@lucide/vue';
import Heading from '@/components/layout/Heading.vue';
import { Button } from '@/components/ui/button';

type BackupRow = {
    id: number;
    file_name: string;
    size_label: string | null;
    row_count_label: string | null;
    status: 'completed' | 'processing' | 'incomplete';
    status_label: string;
    created_by: string;
    created_date_formatted: string;
    created_time_formatted: string;
};

type LinkItem = { url: string | null; label: string; active: boolean };

defineProps<{
    backups: {
        data: BackupRow[];
        links: LinkItem[];
        from: number | null;
        to: number | null;
        total: number;
    };
    unavailableReason: string | null;
}>();

function refreshHistory(): void {
    window.setTimeout(() => router.reload({ only: ['backups'] }), 1500);
}

function statusClass(status: BackupRow['status']): string {
    if (status === 'completed') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-700';
    }
    if (status === 'processing') {
        return 'border-amber-200 bg-amber-50 text-amber-800';
    }
    return 'border-red-200 bg-red-50 text-red-700';
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pengaturan', href: '/settings' },
            { title: 'Backup', href: '/settings/backup' },
        ],
    },
});
</script>

<template>
    <Head title="Backup" />

    <h1 class="sr-only">Backup</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Backup"
            description="Unduh salinan lengkap database PrimaPOS dalam format SQL."
        />

        <section class="app-card divide-y">
            <div
                class="app-card-body flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="max-w-2xl">
                    <h2 class="font-semibold">Backup SQL</h2>
                    <p class="text-muted-foreground mt-1 text-sm">
                        File berisi struktur tabel dan seluruh data: produk,
                        stok, penjualan, Shift, staf, dan pengaturan. File ini
                        bisa dipakai untuk memulihkan PrimaPOS ke database
                        kosong.
                    </p>
                </div>
                <Button v-if="!unavailableReason" as-child class="shrink-0">
                    <a href="/settings/backup/download" @click="refreshHistory">
                        <Download class="size-4" />
                        Unduh Backup SQL
                    </a>
                </Button>
                <Button v-else type="button" class="shrink-0" disabled>
                    <Download class="size-4" />
                    Unduh Backup SQL
                </Button>
            </div>
            <div class="app-card-body">
                <div
                    class="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                >
                    <ShieldAlert class="mt-0.5 size-4 shrink-0" />
                    <p v-if="unavailableReason">{{ unavailableReason }}</p>
                    <p v-else>
                        File backup memuat kata sandi staf dan kredensial Mesin POS. Simpan di tempat yang aman dan jangan dibagikan.
                    </p>
                </div>
            </div>
        </section>

        <section class="app-card overflow-hidden">
            <div class="app-card-body border-b">
                <h2 class="font-semibold">Riwayat Backup</h2>
                <p class="text-muted-foreground mt-1 text-sm">
                    Setiap unduhan tercatat beserta pengguna dan waktunya.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm">
                    <thead class="bg-muted/40 text-muted-foreground text-left">
                        <tr>
                            <th class="px-5 py-3 font-medium">File</th>
                            <th class="px-5 py-3 text-right font-medium">
                                Ukuran
                            </th>
                            <th class="px-5 py-3 text-right font-medium">
                                Jumlah Baris
                            </th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium">User</th>
                            <th class="px-5 py-3 font-medium">Dibuat Pada</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in backups.data"
                            :key="row.id"
                            class="hover:bg-muted/30 border-t"
                        >
                            <td class="px-5 py-4 font-medium break-all">
                                {{ row.file_name }}
                            </td>
                            <td
                                class="px-5 py-4 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ row.size_label ?? '—' }}
                            </td>
                            <td class="px-5 py-4 text-right tabular-nums">
                                {{ row.row_count_label ?? '—' }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="rounded-full border px-2.5 py-1 text-xs font-semibold whitespace-nowrap"
                                    :class="statusClass(row.status)"
                                >
                                    {{ row.status_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4">{{ row.created_by }}</td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <p>{{ row.created_date_formatted }}</p>
                                <p class="text-muted-foreground text-xs">
                                    {{ row.created_time_formatted }}
                                </p>
                            </td>
                        </tr>
                        <tr v-if="!backups.data.length">
                            <td colspan="6" class="px-5 py-16 text-center">
                                <DatabaseBackup
                                    class="text-muted-foreground mx-auto size-8"
                                />
                                <h3 class="mt-3 font-semibold">
                                    Belum ada backup
                                </h3>
                                <p class="text-muted-foreground mt-1 text-sm">
                                    Unduhan backup akan tercatat di sini.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="backups.total"
                class="flex items-center justify-between border-t px-5 py-3"
            >
                <p class="text-muted-foreground text-sm">
                    Menampilkan {{ backups.from }}–{{ backups.to }} dari
                    {{ backups.total }} backup
                </p>
                <div v-if="backups.links.length > 3" class="flex gap-1">
                    <Button
                        v-for="link in backups.links"
                        :key="link.label"
                        as-child
                        variant="outline"
                        size="icon"
                        :disabled="!link.url"
                    >
                        <Link v-if="link.url" :href="link.url" preserve-scroll>
                            <ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4"
                            />
                            <ChevronRight
                                v-else-if="link.label.includes('Next')"
                                class="size-4"
                            />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span v-else>
                            <ChevronLeft
                                v-if="link.label.includes('Previous')"
                                class="size-4"
                            />
                            <ChevronRight v-else class="size-4" />
                        </span>
                    </Button>
                </div>
            </div>
        </section>
    </div>
</template>
