import { EscPosEncoder, wrapPrinterText } from "@/lib/printer/escpos";
import { paperWidthLabel, printerChars, type PaperWidth } from "@/lib/printer/paper";
import type { ReceiptSale } from "@/lib/printer/types";

export function encodeSaleReceipt(
    sale: ReceiptSale,
    storeName: string,
    paperWidth: PaperWidth,
): Uint8Array {
    const width = printerChars(paperWidth);
    const encoder = new EscPosEncoder().initialize();

    encoder.align("center").bold(true).doubleSize(true).line(storeName);
    encoder.doubleSize(false).bold(false);
    if (sale.pos_machine) encoder.line(sale.pos_machine);
    encoder.separator(width).align("left");
    encoder.columns("Invoice", sale.invoice_number, width);
    encoder.columns("Waktu", sale.completed_at, width);
    encoder.columns("Kasir", sale.cashier, width);
    encoder.separator(width);

    for (const item of sale.items) {
        for (const nameLine of wrapPrinterText(item.name, width)) {
            encoder.bold(true).line(nameLine).bold(false);
        }
        if (item.barcode) encoder.line(item.barcode);
        encoder.columns(
            `${formatQuantity(item.quantity)} ${item.unit || "pcs"} x ${item.unit_price_formatted}`,
            item.subtotal_formatted,
            width,
        );
        if (item.discount > 0) {
            encoder.columns("Diskon", `-${item.discount_formatted}`, width);
            encoder.columns("Total", item.total_formatted, width);
        }
    }

    encoder.separator(width);
    encoder.columns("Subtotal", sale.subtotal_formatted, width);
    encoder.columns(
        "Diskon",
        sale.discount > 0 ? `-${sale.discount_formatted}` : sale.discount_formatted,
        width,
    );
    encoder.separator(width, "=");
    encoder.bold(true).columns("Total", sale.total_formatted, width).bold(false);
    encoder.columns(sale.payment_method_label, sale.amount_paid_formatted, width);
    if (sale.payment_reference) {
        encoder.columns("Referensi", sale.payment_reference, width);
    }
    encoder.columns("Kembalian", sale.change_amount_formatted, width);
    encoder.feed(1).align("center").line("Terima kasih sudah berbelanja.");
    encoder.feed(3).cut();

    return encoder.encode();
}

export function encodeTestReceipt(input: {
    storeName: string;
    printerName: string;
    paperWidth: PaperWidth;
    machineName: string | null;
    printedAt: string;
}): Uint8Array {
    const width = printerChars(input.paperWidth);
    const encoder = new EscPosEncoder().initialize();

    encoder.align("center").bold(true).doubleSize(true).line(input.storeName);
    encoder.doubleSize(false).line("Tes koneksi printer").bold(false);
    encoder.separator(width).align("left");
    encoder.columns("Printer", input.printerName, width);
    encoder.columns("Kertas", paperWidthLabel(input.paperWidth), width);
    encoder.columns("Waktu", input.printedAt, width);
    if (input.machineName) {
        encoder.columns("Mesin", input.machineName, width);
    }
    encoder.separator(width);
    encoder.align("center");
    for (const line of wrapPrinterText(
        "Jika struk ini tercetak, koneksi printer siap dipakai di kasir.",
        width,
    )) {
        encoder.line(line);
    }
    encoder.feed(3).cut();

    return encoder.encode();
}

function formatQuantity(quantity: number): string {
    return Number.isInteger(quantity) ? String(quantity) : String(quantity).replace(".", ",");
}
