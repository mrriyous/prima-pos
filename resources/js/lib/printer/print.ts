import { receiptPrinter } from '@/lib/printer/connection';
import {
    isPrinterPaired,
    loadPrinterPreferences,
} from '@/lib/printer/preferences';
import {
    encodeReceiptLines,
    encodeTestReceipt,
    saleReceiptLines,
    type ReceiptPrintLine,
} from '@/lib/printer/receipt';
import type { ReceiptLayout, ReceiptSale } from '@/lib/printer/types';

export async function printSaleReceipt(
    sale: ReceiptSale,
    layout: ReceiptLayout,
): Promise<void> {
    const prefs = loadPrinterPreferences();
    await printReceiptLines(saleReceiptLines(sale, layout, prefs.paperWidth));
}

export async function printReceiptLines(
    lines: ReceiptPrintLine[],
): Promise<void> {
    await receiptPrinter.print(encodeReceiptLines(lines));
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
            printerName: state.deviceName ?? prefs.lastDeviceName ?? 'Printer',
            paperWidth: prefs.paperWidth,
            machineName: input.machineName,
            printedAt: new Intl.DateTimeFormat('id-ID', {
                dateStyle: 'medium',
                timeStyle: 'short',
            }).format(new Date()),
        }),
    );
}

export async function printCheckoutReceipt(
    sale: ReceiptSale,
    layout: ReceiptLayout,
): Promise<void> {
    const prefs = loadPrinterPreferences();
    if (!prefs.autoPrint || !isPrinterPaired(prefs)) return;
    await printSaleReceipt(sale, layout);
}
