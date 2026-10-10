import { http } from '@/services/api';

export type InventoryProductUnit = {
    id: number;
    name: string;
    abbreviation: string;
    conversion_quantity: number;
    is_base_unit: boolean;
    is_default_purchase_unit: boolean;
    is_default_sale_unit: boolean;
};

export type InventoryProductOption = {
    id: number;
    name: string;
    sku: string;
    unit: string;
    stock: number;
    cost_price: number;
    average_cost: number;
    minimum_stock: number;
    is_low_stock: boolean;
    image_url: string | null;
    units: InventoryProductUnit[];
};

export type InventoryProductParams = {
    location_id?: number;
    ids?: number[];
};

export async function searchInventoryProducts(
    query: string,
    signal?: AbortSignal,
    url = '/inventory/products',
    params: InventoryProductParams = {},
): Promise<InventoryProductOption[]> {
    const response = await http.get<{ data: InventoryProductOption[] }>(url, {
        params: { ...params, q: query || undefined },
        signal,
    });

    return response.data.data;
}

/** Stock and average cost of [ids] at the outlet [locationId]. */
export async function inventoryProductsAt(
    locationId: number,
    ids: number[],
): Promise<InventoryProductOption[]> {
    return searchInventoryProducts('', undefined, '/inventory/products', {
        location_id: locationId,
        ids,
    });
}
