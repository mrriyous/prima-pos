import { http } from '@/services/api';

export type ProductCategoryOption = {
    id: number;
    name: string;
    code: string;
};

export async function createProductCategory(
    name: string,
    code: string,
): Promise<ProductCategoryOption> {
    const response = await http.post<{
        message: string;
        category: ProductCategoryOption;
    }>('/product-categories', { name, code });

    return response.data.category;
}
