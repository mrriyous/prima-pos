import { receiptPrinter } from "@/lib/printer/connection";
import { isPrinterPaired, loadPrinterPreferences } from "@/lib/printer/preferences";
import {
    encodeSaleReceipt,
    encodeTestReceipt,
    type ReceiptStoreIdentity,
} from "@/lib/printer/receipt";
import type { ReceiptSale } from "@/lib/printer/types";

export async function printSaleReceipt(
    sale: ReceiptSale,
    store: ReceiptStoreIdentity,
): Promise<void> {
    const prefs = loadPrinterPreferences();
    await receiptPrinter.print(encodeSaleReceipt(sale, store, prefs.paperWidth));
}

export async function printTestReceipt(input: {
    storeName: string;
    machineName: string | null;
}): Promise<void> {
    const prefs = loadPrinterPreferences();
    const state = receiptPrinter.getState();
    await receiptPrinter.print(
        encodeTestReceipt({
            storeName: input.storeName,
            printerName: state.deviceName ?? prefs.lastDeviceName ?? "Printer",
            paperWidth: prefs.paperWidth,
            machineName: input.machineName,
            printedAt: new Intl.DateTimeFormat("id-ID", {
                dateStyle: "medium",
                timeStyle: "short",
            }).format(new Date()),
        }),
    );
}

export async function printCheckoutReceipt(
    sale: ReceiptSale,
    store: ReceiptStoreIdentity,
): Promise<void> {
    const prefs = loadPrinterPreferences();
    if (!prefs.autoPrint || !isPrinterPaired(prefs)) return;
    await printSaleReceipt(sale, store);
}
