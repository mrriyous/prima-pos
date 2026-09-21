import { http } from '@/services/api';

export type CashMovementType = 'cash_in' | 'cash_out';

export function openShift(openingBalance: number) {
    return http.post('/store-operations/open', {
        opening_balance: openingBalance,
    });
}

export function addCashMovement(data: {
    type: CashMovementType;
    amount: number;
    reason: string;
}) {
    return http.post('/store-operations/movements', data);
}

export function closeShift(data: {
    closing_counted_balance: number;
    closing_notes: string;
}) {
    return http.post('/store-operations/close', data);
}
