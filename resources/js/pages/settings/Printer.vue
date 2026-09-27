<script setup lang="ts">
import { Head, usePage } from "@inertiajs/vue3";
import { Bluetooth, Plug, Printer, Unplug } from "@lucide/vue";
import { computed } from "vue";
import { toast } from "vue-sonner";
import CustomSelect from "@/components/form/CustomSelect.vue";
import { notifySuccess } from "@/lib/notify";
import { printerErrorMessage } from "@/lib/printer/connection";
import { useReceiptPrinter } from "@/composables/useReceiptPrinter";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import { edit } from "@/routes/printer";

const page = usePage();
const printer = useReceiptPrinter();
const machineName = computed(
    () => page.props.selectedPosMachine?.name ?? page.props.activeShift?.pos_machine_name ?? null,
);
const statusLabel = computed(() => {
    if (printer.connection.connecting) return "Menghubungkan…";
    if (printer.connection.connected) return "Terhubung";
    if (printer.preferences.transport) return "Siap dipakai ulang";

    return "Belum dihubungkan";
});

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Pengaturan", href: "/settings" },
            { title: "Printer", href: edit() },
        ],
    },
});

async function handlePairBluetooth(): Promise<void> {
    try {
        await printer.pairBluetooth();
        notifySuccess("Printer Bluetooth terhubung.");
    } catch (error) {
        toast.error(printerErrorMessage(error));
    }
}

async function handlePairSerial(): Promise<void> {
    try {
        await printer.pairSerial();
        notifySuccess("Port printer terhubung.");
    } catch (error) {
        toast.error(printerErrorMessage(error));
    }
}

async function handleTestPrint(): Promise<void> {
    try {
        await printer.testPrint({
            storeName: page.props.business?.name ?? page.props.name,
            machineName: machineName.value,
        });
        notifySuccess("Struk tes dikirim ke printer.");
    } catch (error) {
        toast.error(printerErrorMessage(error));
    }
}

async function handleDisconnect(): Promise<void> {
    try {
        await printer.disconnect();
        notifySuccess("Koneksi printer diputus.");
    } catch (error) {
        toast.error(printerErrorMessage(error));
    }
}

async function handleForget(): Promise<void> {
    try {
        await printer.forget();
        notifySuccess("Printer dihapus dari mesin ini.");
    } catch (error) {
        toast.error(printerErrorMessage(error));
    }
}
</script>

<template>
    <Head title="Printer struk" />

    <main class="app-page">
        <header class="app-page-header">
            <div>
                <h1 class="app-page-title">Printer struk</h1>
                <p class="text-muted-foreground mt-1 text-sm">
                    Hubungkan printer thermal di mesin kasir ini, lalu tes cetak sebelum shift
                    ramai.
                </p>
            </div>
        </header>

        <div class="mx-auto w-full max-w-2xl space-y-6">
            <p
                v-if="!printer.support.bluetooth && !printer.support.serial"
                class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                Browser ini tidak bisa mencetak langsung ke Bluetooth. Gunakan Chrome atau Edge di
                komputer kasir. Safari dan iPhone tidak didukung.
            </p>

            <section class="app-card">
                <div class="app-card-header">
                    <h2 class="font-semibold">Status koneksi</h2>
                </div>
                <div class="app-card-body space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <span class="text-muted-foreground">Printer</span>
                        <span class="text-right font-medium">
                            {{
                                printer.connection.deviceName ||
                                printer.preferences.lastDeviceName ||
                                "Belum dipilih"
                            }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-4">
                        <span class="text-muted-foreground">Koneksi</span>
                        <span
                            class="font-medium"
                            :class="
                                printer.connection.connected ? 'text-primary' : 'text-amber-800'
                            "
                        >
                            {{ statusLabel }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-4">
                        <span class="text-muted-foreground">Bluetooth</span>
                        <span>
                            {{ printer.support.bluetooth ? "Didukung" : "Tidak didukung" }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-4">
                        <span class="text-muted-foreground">Port COM/USB</span>
                        <span>
                            {{ printer.support.serial ? "Didukung" : "Tidak didukung" }}
                        </span>
                    </div>
                    <p
                        v-if="printer.actionError || printer.connection.error"
                        class="text-destructive"
                    >
                        {{ printer.actionError || printer.connection.error }}
                    </p>
                    <p
                        v-else-if="printer.preferences.transport && !printer.connection.connected"
                        class="text-muted-foreground text-xs"
                    >
                        Printer tersimpan di mesin ini. Cetak berikutnya akan mencoba menyambung
                        otomatis.
                    </p>
                </div>
            </section>

            <section class="app-card">
                <div class="app-card-header">
                    <h2 class="font-semibold">Pengaturan kertas</h2>
                </div>
                <div class="app-card-body app-form-stack">
                    <div class="app-form-field">
                        <Label for="paper-width">Lebar kertas</Label>
                        <CustomSelect
                            id="paper-width"
                            :model-value="String(printer.preferences.paperWidth)"
                            :options="printer.paperWidthOptions"
                            :search-threshold="0"
                            placeholder="Pilih lebar kertas"
                            @update:model-value="printer.setPaperWidth"
                        />
                    </div>
                    <Label for="auto-print" class="flex items-start gap-3 rounded-lg border p-4">
                        <Checkbox
                            id="auto-print"
                            class="mt-0.5"
                            :model-value="printer.preferences.autoPrint"
                            @update:model-value="printer.setAutoPrint(Boolean($event))"
                        />
                        <span>
                            <span class="block text-sm font-semibold"
                                >Cetak otomatis setelah bayar</span
                            >
                            <span class="text-muted-foreground mt-1 block text-xs">
                                Kalau printer tersimpan, struk dikirim tanpa dialog cetak browser.
                            </span>
                        </span>
                    </Label>
                </div>
            </section>

            <section class="app-card">
                <div class="app-card-header">
                    <h2 class="font-semibold">Tes koneksi</h2>
                </div>
                <div class="app-card-body space-y-4">
                    <p class="text-muted-foreground text-sm">
                        Pilih Bluetooth untuk printer BLE. Jika printer tidak muncul, pasangkan dulu
                        di Windows lalu pilih port COM/USB. Setelah sekali terhubung, printer
                        disimpan di browser mesin ini.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            :disabled="!printer.support.bluetooth || printer.connection.connecting"
                            @click="handlePairBluetooth"
                        >
                            <Bluetooth class="size-4" />Hubungkan Bluetooth
                        </Button>
                        <Button
                            variant="outline"
                            :disabled="!printer.support.serial || printer.connection.connecting"
                            @click="handlePairSerial"
                        >
                            <Plug class="size-4" />Hubungkan COM/USB
                        </Button>
                        <Button
                            variant="outline"
                            :disabled="printer.connection.connecting || printer.connection.printing"
                            @click="handleTestPrint"
                        >
                            <Printer class="size-4" />Tes cetak
                        </Button>
                        <Button
                            variant="outline"
                            :disabled="
                                !printer.connection.connected || printer.connection.connecting
                            "
                            @click="handleDisconnect"
                        >
                            <Unplug class="size-4" />Putuskan
                        </Button>
                        <Button
                            variant="outline"
                            class="border-destructive/30 text-destructive hover:border-destructive/50 hover:bg-destructive/10 hover:text-destructive"
                            :disabled="
                                !printer.preferences.transport && !printer.connection.deviceName
                            "
                            @click="handleForget"
                        >
                            Lupakan printer
                        </Button>
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>
