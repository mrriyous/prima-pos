export type Product = {
    id: number;
    product_unit_id: number;
    name: string;
    sku: string;
    barcode: string | null;
    barcodes: string[];
    unit: string;
    unit_abbreviation: string;
    conversion_quantity: number;
    selling_price: number;
    price_formatted: string;
    stock_quantity: number;
    stock_label: string;
    is_low_stock: boolean;
    category_id: number | null;
    category_name: string | null;
};

export type DiscountMode = 'amount' | 'percent';
export type DiscountPanel = 'item' | 'receipt' | null;

export type CartItem = Product & {
    quantity: number;
    discountMode: DiscountMode;
    discountValue: number;
    discountReason: string;
};

export const DISCOUNT_MODE_OPTIONS = [
    ['amount', 'Nominal'],
    ['percent', 'Persen'],
] as const;

export function productCodes(product: Pick<Product, 'barcodes'>): string[] {
    return (product.barcodes ?? []).map((barcode) => String(barcode ?? ''));
}

export function discountAmount(
    mode: DiscountMode,
    value: number,
    base: number,
): number {
    const numericValue = Math.max(0, Number(value || 0));
    return mode === 'percent'
        ? Math.round((base * numericValue) / 100)
        : numericValue;
}

export function itemGrossSubtotal(item: CartItem): number {
    return item.selling_price * item.quantity;
}

export function itemDiscountAmount(item: CartItem): number {
    return discountAmount(
        item.discountMode,
        item.discountValue,
        itemGrossSubtotal(item),
    );
}

export function itemNetSubtotal(item: CartItem): number {
    return Math.max(0, itemGrossSubtotal(item) - itemDiscountAmount(item));
}
