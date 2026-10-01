import type { PaperWidth } from "@/lib/printer/paper";

export type { PaperWidth };

export type PrinterTransport = "bluetooth" | "serial";

export type PrinterPreferences = {
    paperWidth: PaperWidth;
    autoPrint: boolean;
    lastDeviceName: string | null;
    bluetoothDeviceId: string | null;
    transport: PrinterTransport | null;
};

export type ReceiptItem = {
    name: string;
    quantity: number;
    unit: string | null;
    /** Quantity × price, before the item discount. */
    subtotal_formatted: string;
    /** Item-level discount only; the receipt discount is printed once in the totals. */
    discount: number;
    discount_formatted: string;
    /** "5%" when the cashier entered a percentage; null for a nominal discount. */
    discount_percentage_label: string | null;
    returned_quantity?: number;
};

export type ReceiptSale = {
    invoice_number: string;
    /** Store-local DD/MM/YY. */
    completed_date: string;
    /** Store-local HH:mm. */
    completed_time: string;
    cashier: string;
    status_label?: string | null;
    payment_method_label: string;
    payment_reference: string | null;
    payment_fields?: Array<{ key: string; label: string; value: string }>;
    /** Before any discount. */
    subtotal_formatted: string;
    item_discount: number;
    item_discount_formatted: string;
    receipt_discount: number;
    receipt_discount_formatted: string;
    receipt_discount_percentage_label: string | null;
    total_formatted: string;
    refunded_amount?: number;
    refunded_amount_formatted?: string;
    amount_paid_formatted: string;
    change_amount_formatted: string;
    items: ReceiptItem[];
};

export type ReceiptLine = {
    text: string;
    center: boolean;
};

export type ReceiptLayout = {
    header: ReceiptLine[];
    footer: ReceiptLine[];
};

export type PrinterConnectionState = {
    connected: boolean;
    connecting: boolean;
    printing: boolean;
    deviceName: string | null;
    transport: PrinterTransport | null;
    error: string | null;
};
