<?php

namespace App\Services\Sales\Reports;

use App\Contracts\Reports\ReportContract;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnPayment;
use App\Support\Reports\ReportContext;

final class SalesByPaymentMethodReport implements ReportContract
{
    public function __construct(private readonly ReportContext $reports) {}

    public function run(array $filters): array
    {
        $context = $this->reports->resolve($filters);
        $received = SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.business_id', $context['business_id'])
            ->whereIn('sales.location_id', $context['location_ids'])
            ->whereBetween('sales.local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->whereNull('sales.deleted_at')
            ->selectRaw('sale_payments.method_code, MAX(sale_payments.method_name) as method_name, COUNT(*) as payment_count, COALESCE(SUM(sale_payments.amount), 0) as received')
            ->groupBy('sale_payments.method_code')
            ->get()
            ->keyBy('method_code');

        $refunded = SaleReturnPayment::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_payments.sale_return_id')
            ->where('sale_returns.business_id', $context['business_id'])
            ->whereIn('sale_returns.location_id', $context['location_ids'])
            ->whereBetween('sale_returns.local_date', [$context['from'], $context['to'].' 23:59:59'])
            ->where('sale_returns.status', SaleReturn::STATUS_COMPLETED)
            ->where('sale_returns.type', SaleReturn::TYPE_RETURN)
            ->where('sale_return_payments.status', SaleReturnPayment::STATUS_COMPLETED)
            ->whereNull('sale_returns.deleted_at')
            ->selectRaw('sale_return_payments.payment_method as method_code, COUNT(*) as refund_count, COALESCE(SUM(sale_return_payments.amount), 0) as refunded')
            ->groupBy('sale_return_payments.payment_method')
            ->get()
            ->keyBy('method_code');

        $codes = $received->keys()->merge($refunded->keys())->unique()->values();
        $rows = $codes->map(function (string $code) use ($received, $refunded): array {
            $payment = $received->get($code);
            $refund = $refunded->get($code);
            $receivedAmount = (float) ($payment->received ?? 0);
            $refundedAmount = (float) ($refund->refunded ?? 0);

            return [
                'code' => $code,
                'method' => (string) ($payment->method_name ?? $this->methodLabel($code)),
                'payment_count' => (int) ($payment->payment_count ?? 0),
                'refund_count' => (int) ($refund->refund_count ?? 0),
                'received_raw' => $receivedAmount,
                'refunded_raw' => $refundedAmount,
                'net_raw' => $receivedAmount - $refundedAmount,
            ];
        })->sortByDesc('net_raw')->values();

        $totalReceived = (float) $rows->sum('received_raw');
        $totalRefunded = (float) $rows->sum('refunded_raw');
        $totalNet = $totalReceived - $totalRefunded;

        return [
            'meta' => $context['meta'],
            'kpis' => [
                ['key' => 'received', 'label' => 'Pembayaran diterima', 'value' => $this->reports->money($totalReceived), 'value_raw' => $totalReceived, 'icon' => 'ArrowDownToLine'],
                ['key' => 'refunded', 'label' => 'Dana dikembalikan', 'value' => $this->reports->money($totalRefunded), 'value_raw' => $totalRefunded, 'icon' => 'Undo2'],
                ['key' => 'net', 'label' => 'Penerimaan neto', 'value' => $this->reports->money($totalNet), 'value_raw' => $totalNet, 'icon' => 'WalletCards'],
                ['key' => 'methods', 'label' => 'Metode digunakan', 'value' => number_format($rows->count(), 0, ',', '.'), 'value_raw' => $rows->count(), 'icon' => 'CreditCard'],
            ],
            'chart' => [
                'type' => 'bar',
                'labels' => $rows->pluck('method')->all(),
                'datasets' => [['label' => 'Penerimaan neto', 'data' => $rows->pluck('net_raw')->map(fn ($value): float => (float) $value)->all(), 'color' => '#059669']],
            ],
            'table' => [
                'columns' => [
                    ['key' => 'method', 'label' => 'Metode pembayaran', 'align' => 'left'],
                    ['key' => 'payments', 'label' => 'Pembayaran', 'align' => 'right'],
                    ['key' => 'received', 'label' => 'Diterima', 'align' => 'right'],
                    ['key' => 'refunds', 'label' => 'Retur', 'align' => 'right'],
                    ['key' => 'refunded', 'label' => 'Dikembalikan', 'align' => 'right'],
                    ['key' => 'net', 'label' => 'Neto', 'align' => 'right'],
                ],
                'rows' => $rows->map(fn (array $row): array => [
                    'method' => $row['method'],
                    'payments' => $row['payment_count'],
                    'received' => $this->reports->money($row['received_raw']),
                    'refunds' => $row['refund_count'],
                    'refunded' => $this->reports->money($row['refunded_raw']),
                    'net' => $this->reports->money($row['net_raw']),
                ])->all(),
            ],
        ];
    }

    private function methodLabel(string $code): string
    {
        return match ($code) {
            Sale::PAYMENT_CASH => 'Tunai',
            Sale::PAYMENT_QRIS => 'QRIS',
            Sale::PAYMENT_TRANSFER, 'bank_transfer' => 'Transfer bank',
            default => str($code)->replace('_', ' ')->title()->toString(),
        };
    }
}
