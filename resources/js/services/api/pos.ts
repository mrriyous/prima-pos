import { http } from '@/services/api';
import type { ReceiptSale } from '@/lib/printer/types';

export type CheckoutPaymentField = {
    key: string;
    label: string;
    required: boolean;
};

export type CheckoutPaymentMethod = {
    id: number;
    code: string;
    name: string;
    affects_cash_drawer: boolean;
    fields: CheckoutPaymentField[];
};

export type HeldCartState = {
    items: Array<{
        product_id: number;
        product_unit_id: number;
        name: string;
        unit: string;
        selling_price: number;
        barcode: string | null;
        quantity: number;
        discount_mode: 'amount' | 'percent';
        discount_value: number;
        discount_reason: string | null;
    }>;
    receipt_discount: {
        mode: 'amount' | 'percent';
        value: number;
        reason: string | null;
    };
    payment: {
        method: string;
        reference: string | null;
        fields?: Record<string, string>;
        amount_received: number | null;
    };
};

export type HeldTransaction = {
    id: number;
    status: 'held' | 'recalled';
    held_by: string | null;
    item_count: number;
    item_names: string[];
    total: number;
    total_formatted: string;
    held_at: string;
    held_at_formatted: string;
    cart_state?: HeldCartState;
};

export type HoldTransactionPayload = {
    items: Array<{
        product_id: number;
        product_unit_id: number;
        barcode: string | null;
        quantity: number;
        discount_mode: 'amount' | 'percent';
        discount_value: number;
        discount_reason: string | null;
    }>;
    receipt_discount: {
        mode: 'amount' | 'percent';
        value: number;
        reason: string | null;
    };
    payment: {
        method: string;
        reference: string | null;
        fields: Record<string, string>;
        amount_received: number | null;
    };
};

export type CheckoutPayload = {
    idempotency_key: string;
    items: Array<{
        product_id: number;
        product_unit_id?: number;
        barcode?: string | null;
        quantity: number;
        discount: number;
        discount_percentage: number | null;
        discount_reason: string | null;
    }>;
    discount: number;
    discount_percentage: number | null;
    discount_reason: string | null;
    payment_method: string;
    payment_reference: string | null;
    payment_fields: Record<string, string>;
    amount_received: number;
};

export type CheckoutSale = ReceiptSale & {
    id: number;
    subtotal: number;
    item_discount: number;
    receipt_discount: number;
    receipt_discount_percentage: number | null;
    total: number;
    change_amount: number;
    payment_method: string;
};

export function checkout(payload: CheckoutPayload) {
    return http.post<{ message: string; sale: CheckoutSale }>(
        '/pos/checkout',
        payload,
    );
}

export function listHeldTransactions() {
    return http.get<{ data: HeldTransaction[] }>('/pos/held-transactions');
}

export function holdTransaction(payload: HoldTransactionPayload) {
    return http.post<{
        message: string;
        held_transaction: HeldTransaction;
    }>('/pos/held-transactions', payload);
}

export function recallHeldTransaction(id: number) {
    return http.post<{
        message: string;
        held_transaction: HeldTransaction & { cart_state: HeldCartState };
    }>(`/pos/held-transactions/${id}/recall`);
}
