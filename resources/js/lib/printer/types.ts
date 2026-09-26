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
    barcode: string | null;
    quantity: number;
    unit: string | null;
    unit_price_formatted: string;
    subtotal_formatted: string;
    discount: number;
    discount_formatted: string;
    total_formatted: string;
};

export type ReceiptSale = {
    invoice_number: string;
    completed_at: string;
    cashier: string;
    pos_machine: string;
    payment_method_label: string;
    payment_reference: string | null;
    payment_fields?: Array<{ key: string; label: string; value: string }>;
    subtotal_formatted: string;
    discount: number;
    discount_formatted: string;
    total_formatted: string;
    amount_paid_formatted: string;
    change_amount_formatted: string;
    items: ReceiptItem[];
};

export type PrinterConnectionState = {
    connected: boolean;
    connecting: boolean;
    printing: boolean;
    deviceName: string | null;
    transport: PrinterTransport | null;
    error: string | null;
};
