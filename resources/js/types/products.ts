export type ProductFormData = {
    id: number;
    name: string;
    sku: string;
    cost_price: number;
    product_category_id: number | null;
    minimum_stock: number;
    is_active: boolean;
    base_unit: string;
    image_url: string | null;
};

export type ProductUnitRow = {
    id: number;
    name: string;
    abbreviation: string;
    option_label: string;
    conversion_quantity: number;
    conversion_label: string;
    price: number;
    price_label: string;
    is_base_unit: boolean;
    is_default_sale_unit: boolean;
    is_default_purchase_unit: boolean;
    conversion_locked: boolean;
    barcode_count: number;
};

export type ProductBarcodeRow = {
    id: number;
    barcode: string;
    label: string | null;
    is_primary: boolean;
    product_unit_id: number;
    unit_name: string;
    unit_abbreviation: string;
};
