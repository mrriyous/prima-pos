import { formatPercentage } from '@/lib/money';
import {
    EscPosEncoder,
    padColumns,
    toPrinterText,
    wrapPrinterText,
} from '@/lib/printer/escpos';
import {
    paperWidthLabel,
    printerChars,
    type PaperWidth,
} from '@/lib/printer/paper';
import type {
    ReceiptLayout,
    ReceiptLine,
    ReceiptSale,
} from '@/lib/printer/types';

export type ReceiptPrintLine = {
    text: string;
    center: boolean;
    bold: boolean;
};

/**
 * The single source for the sale receipt layout. The thermal printer, the receipt
 * builder preview, and the sale detail page all render these lines, so what staff
 * see on screen is exactly what the printer produces.
 */
export function saleReceiptLines(
    sale: ReceiptSale,
    layout: ReceiptLayout,
    paperWidth: PaperWidth,
): ReceiptPrintLine[] {
    const width = printerChars(paperWidth);
    const lines: ReceiptPrintLine[] = [];
    const text = (value: string, center = false, bold = false) => {
        for (const line of wrapPrinterText(value, width)) {
            lines.push({ text: line, center, bold });
        }
    };
    const columns = (left: string, right: string, bold = false) => {
        lines.push({
            text: padColumns(left, right, width),
            center: false,
            bold,
        });
    };
    const separator = (character = '-') => {
        lines.push({
            text: character.repeat(width),
            center: false,
            bold: false,
        });
    };
    const layoutLines = (section: ReceiptLine[]) => {
        for (const line of section) {
            const wrapped = wrapPrinterText(line.text, width);
            if (!wrapped.length) {
                lines.push({ text: '', center: line.center, bold: false });
            }
            for (const value of wrapped) {
                lines.push({ text: value, center: line.center, bold: false });
            }
        }
    };

    layoutLines(layout.header);
    if (sale.status_label) text(sale.status_label.toUpperCase(), true, true);
    separator();
    columns(sale.cashier, sale.completed_date);
    columns(sale.invoice_number, sale.completed_time);
    separator();

    for (const item of sale.items) {
        const amount = toPrinterText(item.subtotal_formatted);
        const [firstLine = '', ...overflow] = wrapPrinterText(
            `${formatQuantity(item.quantity)}x ${item.name}`,
            Math.max(1, width - amount.length - 1),
        );
        columns(firstLine, amount);
        for (const line of wrapPrinterText(overflow.join(' '), width - 2)) {
            columns(`  ${line}`, '');
        }
        if (item.discount > 0) {
            columns(
                `  ${discountLabel('Disk', item.discount_percentage)}`,
                `-${item.discount_formatted}`,
            );
        }
        if (item.returned_quantity) {
            columns(
                `  Retur ${formatQuantity(item.returned_quantity)} ${item.unit || 'pcs'}`,
                '',
            );
        }
    }

    separator();
    columns('Subtotal', sale.subtotal_formatted);
    if (sale.item_discount > 0) {
        columns('Diskon item', `-${sale.item_discount_formatted}`);
    }
    if (sale.receipt_discount > 0) {
        columns(
            discountLabel('Diskon struk', sale.receipt_discount_percentage),
            `-${sale.receipt_discount_formatted}`,
        );
    }
    columns('Total', sale.total_formatted, true);
    if (sale.refunded_amount && sale.refunded_amount_formatted) {
        columns('Dikembalikan', `-${sale.refunded_amount_formatted}`);
    }
    columns(sale.payment_method_label, sale.amount_paid_formatted);
    const paymentFields =
        sale.payment_fields?.filter((field) => field.value) ?? [];
    if (paymentFields.length) {
        for (const field of paymentFields) {
            columns(field.label, field.value);
        }
    } else if (sale.payment_reference) {
        columns('Referensi', sale.payment_reference);
    }
    columns('Kembalian', sale.change_amount_formatted);
    if (layout.footer.length) {
        lines.push({ text: '', center: false, bold: false });
        layoutLines(layout.footer);
    }

    return lines;
}

/** A receipt stored as printed text (e.g. by the cashier app); spacing is kept as-is. */
export function textReceiptLines(text: string): ReceiptPrintLine[] {
    return text
        .replace(/\r\n?/g, '\n')
        .replace(/\n+$/, '')
        .split('\n')
        .map((line) => ({
            text: toPrinterText(line).trimEnd(),
            center: false,
            bold: false,
        }));
}

export function encodeReceiptLines(lines: ReceiptPrintLine[]): Uint8Array {
    const encoder = new EscPosEncoder().initialize();
    for (const line of lines) {
        encoder
            .align(line.center ? 'center' : 'left')
            .bold(line.bold)
            .line(line.text);
    }
    encoder.bold(false).align('left').feed(3).cut();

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

    encoder.align('center').bold(true).doubleSize(true).line(input.storeName);
    encoder.doubleSize(false).line('Tes koneksi printer').bold(false);
    encoder.separator(width).align('left');
    encoder.columns('Printer', input.printerName, width);
    encoder.columns('Kertas', paperWidthLabel(input.paperWidth), width);
    encoder.columns('Waktu', input.printedAt, width);
    if (input.machineName) {
        encoder.columns('Mesin', input.machineName, width);
    }
    encoder.separator(width);
    encoder.align('center');
    for (const line of wrapPrinterText(
        'Jika struk ini tercetak, koneksi printer siap dipakai di kasir.',
        width,
    )) {
        encoder.line(line);
    }
    encoder.feed(3).cut();

    return encoder.encode();
}

export function wrapMultilinePrinterText(
    value: string,
    width: number,
): string[] {
    return value.split(/\r?\n/).flatMap((line) => wrapPrinterText(line, width));
}

function discountLabel(label: string, percentage: number | null): string {
    return percentage === null
        ? label
        : `${label} ${formatPercentage(percentage)}%`;
}

function formatQuantity(quantity: number): string {
    return Number.isInteger(quantity)
        ? String(quantity)
        : String(quantity).replace('.', ',');
}
