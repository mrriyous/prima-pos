import { DEFAULT_PAPER_WIDTH, isPaperWidth } from "@/lib/printer/paper";
import type { PrinterPreferences } from "@/lib/printer/types";

const STORAGE_KEY = "primapos.receipt-printer";

const defaults: PrinterPreferences = {
    paperWidth: DEFAULT_PAPER_WIDTH,
    autoPrint: true,
    lastDeviceName: null,
    bluetoothDeviceId: null,
    transport: null,
};

export function loadPrinterPreferences(): PrinterPreferences {
    if (typeof window === "undefined") {
        return { ...defaults };
    }

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) return { ...defaults };
        const parsed = JSON.parse(raw) as Partial<PrinterPreferences>;

        return {
            paperWidth: isPaperWidth(parsed.paperWidth) ? parsed.paperWidth : defaults.paperWidth,
            autoPrint:
                typeof parsed.autoPrint === "boolean" ? parsed.autoPrint : defaults.autoPrint,
            lastDeviceName:
                typeof parsed.lastDeviceName === "string" ? parsed.lastDeviceName : null,
            bluetoothDeviceId:
                typeof parsed.bluetoothDeviceId === "string" ? parsed.bluetoothDeviceId : null,
            transport:
                parsed.transport === "bluetooth" || parsed.transport === "serial"
                    ? parsed.transport
                    : null,
        };
    } catch {
        return { ...defaults };
    }
}

export function savePrinterPreferences(preferences: PrinterPreferences): void {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(preferences));
}

export function isPrinterPaired(
    preferences: PrinterPreferences = loadPrinterPreferences(),
): boolean {
    return preferences.transport !== null;
}
