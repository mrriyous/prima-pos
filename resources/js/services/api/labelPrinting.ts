import { http } from '@/services/api';

export type LabelOptions = {
    show_name: boolean;
    show_price: boolean;
    show_unit: boolean;
    show_sku: boolean;
    show_barcode: boolean;
    show_barcode_number: boolean;
};

export type LabelBatchPayload = {
    label_type: string;
    template: string;
    options: LabelOptions;
    items: Array<{ product_unit_id: number; quantity: number }>;
};

export type LabelBatchResponse = {
    id: number;
    print_url: string;
};

export async function createLabelBatch(
    payload: LabelBatchPayload,
): Promise<LabelBatchResponse> {
    const response = await http.post('/label-printing/batches', payload);
    return response.data.data;
}

export async function reprintLabelBatch(
    batchId: number,
): Promise<LabelBatchResponse> {
    const response = await http.post(
        `/label-printing/batches/${batchId}/reprint`,
    );
    return response.data.data;
}
