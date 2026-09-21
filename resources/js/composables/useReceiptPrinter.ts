import { onMounted, onUnmounted, reactive, ref } from "vue";
import { printerErrorMessage, receiptPrinter } from "@/lib/printer/connection";
import { PAPER_WIDTH_OPTIONS, parsePaperWidth, type PaperWidth } from "@/lib/printer/paper";
import { loadPrinterPreferences, savePrinterPreferences } from "@/lib/printer/preferences";
import { printTestReceipt } from "@/lib/printer/print";
import type { PrinterConnectionState, PrinterPreferences } from "@/lib/printer/types";

export function useReceiptPrinter() {
    const support = reactive(receiptPrinter.browserSupport());
    const preferences = reactive<PrinterPreferences>(loadPrinterPreferences());
    const connection = reactive<PrinterConnectionState>(receiptPrinter.getState());
    const actionError = ref<string | null>(null);
    let unsubscribe: (() => void) | undefined;

    function syncPreferences(): void {
        Object.assign(preferences, loadPrinterPreferences());
    }

    onMounted(() => {
        Object.assign(support, receiptPrinter.browserSupport());
        syncPreferences();
        unsubscribe = receiptPrinter.subscribe((state) => {
            Object.assign(connection, state);
            syncPreferences();
        });
        void receiptPrinter.restoreIfPaired().then(() => {
            syncPreferences();
        });
    });

    onUnmounted(() => {
        unsubscribe?.();
    });

    function persist(): void {
        savePrinterPreferences({ ...preferences });
        syncPreferences();
    }

    function setPaperWidth(paperWidth: string): void {
        const parsed = parsePaperWidth(paperWidth);
        if (parsed === null) return;
        preferences.paperWidth = parsed;
        persist();
    }

    function setAutoPrint(enabled: boolean): void {
        preferences.autoPrint = enabled;
        persist();
    }

    async function run(action: () => Promise<void>): Promise<void> {
        actionError.value = null;
        try {
            await action();
            syncPreferences();
        } catch (error) {
            actionError.value = printerErrorMessage(error);
            syncPreferences();
            throw error;
        }
    }

    return {
        support,
        preferences,
        connection,
        actionError,
        paperWidthOptions: PAPER_WIDTH_OPTIONS,
        setPaperWidth,
        setAutoPrint,
        pairBluetooth: () => run(() => receiptPrinter.pairBluetooth()),
        pairSerial: () => run(() => receiptPrinter.pairSerial()),
        disconnect: () => run(() => receiptPrinter.disconnect()),
        forget: () => run(() => receiptPrinter.forget()),
        testPrint: (input: { storeName: string; machineName: string | null }) =>
            run(() => printTestReceipt(input)),
    };
}

export type { PaperWidth };
