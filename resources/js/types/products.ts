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
    allows_decimal_quantity: boolean;
    type_label: string;
    main_price_id: number | null;
    price: number;
    price_label: string;
    price_wholesale: number;
    price_wholesale_label: string;
    price_updated_date: string | null;
    price_updated_time: string | null;
    is_base_unit: boolean;
    is_default_sale_unit: boolean;
    is_default_purchase_unit: boolean;
    conversion_locked: boolean;
    barcode_count: number;
    location_prices: ProductLocationPrice[];
    price_history: ProductPriceHistory[];
};

export type ProductLocationPrice = {
    location_id: number;
    location_name: string;
    location_code: string;
    amount: number | null;
    amount_label: string;
    source: 'standard' | 'location';
    source_label: string;
};

export type ProductPriceHistory = {
    id: number;
    location_id: number | null;
    scope_label: string;
    amount: number;
    amount_label: string;
    amount_wholesale: number;
    amount_wholesale_label: string;
    starts_at: string | null;
    starts_at_label: string | null;
    starts_date: string | null;
    starts_time: string | null;
    ends_at: string | null;
    ends_at_label: string | null;
    ends_date: string | null;
    ends_time: string | null;
    active_period: string;
    updated_date: string | null;
    updated_time: string | null;
    reason: string | null;
    creator_name: string | null;
    status: 'current' | 'scheduled' | 'ended' | 'cancelled';
    status_label: string;
    delete_description: string;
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
