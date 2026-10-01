<?php

namespace App\Services\Shifts;

use App\Models\CashierShift;
use App\Models\Sale;
use App\Support\StoreTimezone;
use Illuminate\Support\Carbon;

class ZReportService
{
    /** Snapshot financial records, never recalculate a saved closing report. */
    public function snapshot(CashierShift $shift): array
    {
        $shift->loadMissing(['cashier', 'posMachine', 'business', 'location']);
        $allSales = $shift->sales()->with('payments')->orderBy('id')->get();
        $sales = $allSales->where('status', '!=', Sale::STATUS_VOIDED)->values();
        $returns = $shift->saleReturns()->orderBy('id')->get();
        $movements = $shift->movements()->orderBy('id')->get();
        $payments = [];
        $cashSales = 0.0;
        foreach ($sales as $sale) {
            foreach ($sale->payments as $payment) {
                $code = $payment->method_code;
                if (! isset($payments[$code])) {
                    $payments[$code] = ['name' => $payment->method_name, 'received' => 0, 'refunded' => 0];
                }
                $payments[$code]['received'] += (float) $payment->amount;
                if ($code === Sale::PAYMENT_CASH) {
                    $cashSales += (float) $payment->amount;
                }
            }
        }
        foreach ($returns as $return) {
            $code = $return->refund_method;
            if (! isset($payments[$code])) {
                $payments[$code] = ['name' => $code, 'received' => 0, 'refunded' => 0];
            }
            $payments[$code]['refunded'] += (float) $return->total_amount;
        }
        ksort($payments);
        $location = $shift->location;
        $offset = $location?->timezone_offset;

        return [
            'shift_id' => $shift->id,
            'business' => $shift->business?->name,
            'location' => $location?->name,
            'address' => $location?->formattedAddress(),
            'phone' => $location?->phone,
            'timezone_offset' => $offset === null ? (int) config('pos.display_timezone_offset', 420) : (int) $offset,
            'cashier' => $shift->cashier?->name,
            'machine' => $shift->posMachine?->name,
            'opened_at' => $shift->opened_at->toIso8601String(),
            'transaction_count' => $sales->count(),
            'voided_count' => $allSales->count() - $sales->count(),
            'first_invoice' => $sales->first()?->invoice_number,
            'last_invoice' => $sales->last()?->invoice_number,
            'gross_sales' => (float) $sales->sum('subtotal'),
            'discounts' => (float) $sales->sum('discount'),
            'sales' => (float) $sales->sum('total'),
            'refunds' => (float) $returns->sum('total_amount'),
            'net_sales' => (float) $sales->sum('total') - (float) $returns->sum('total_amount'),
            'opening_cash' => (float) $shift->opening_balance,
            'cash_sales' => $cashSales,
            'cash_refunds' => (float) $returns->where('refund_method', Sale::PAYMENT_CASH)->sum('total_amount'),
            'cash_in' => (float) $movements->where('type', 'cash_in')->sum('amount'),
            'cash_out' => (float) $movements->where('type', 'cash_out')->sum('amount'),
            'expected_cash' => $shift->expected_balance,
            'payments' => $payments,
        ];
    }

    public function revision(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    public function render(array $snapshot, float $counted, ?string $notes, ?string $closedAt, int $width): array
    {
        $number = 'Z-'.str_pad((string) $snapshot['shift_id'], 8, '0', STR_PAD_LEFT);
        $difference = $counted - $snapshot['expected_cash'];
        $report = [
            'report_number' => $number,
            'template_version' => 2,
            'characters_per_line' => $width,
            'revision' => $this->revision($snapshot),
            'closed_at' => $closedAt,
            'counted_cash' => $counted,
            'difference' => $difference,
            'notes' => $notes,
            'snapshot' => $snapshot,
        ];
        $closed = $closedAt !== null;
        $offset = (int) $snapshot['timezone_offset'];
        $double = str_repeat('=', $width);
        $single = str_repeat('-', $width);

        $lines = [$double];
        $this->center($lines, (string) $snapshot['business'], $width);
        $this->center($lines, (string) $snapshot['address'], $width);
        if (filled($snapshot['phone'])) {
            $this->center($lines, 'Telp: '.$snapshot['phone'], $width);
        }
        $lines[] = $double;
        $this->center($lines, $closed ? '*** Z-REPORT ***' : '*** Z-REPORT ***', $width);
        $lines[] = $double;
        $this->row($lines, 'No. laporan', $number, $width);
        $this->row($lines, 'Mesin POS', (string) $snapshot['machine'], $width);
        $this->row($lines, 'Kasir', (string) $snapshot['cashier'], $width);
        $this->row($lines, 'Buka', $this->dateTime($snapshot['opened_at'], $offset), $width);
        if ($closed) {
            $this->row($lines, 'Tutup', $this->dateTime($closedAt, $offset), $width);
        } else {
            $this->row($lines, 'Dicetak', $this->dateTime(now()->toIso8601String(), $offset), $width);
        }
        $this->row($lines, 'Status', $closed ? 'DITUTUP' : 'BELUM DITUTUP', $width);
        $lines[] = $single;

        $this->section($lines, 'RINGKASAN PENJUALAN', $width);
        $this->row($lines, 'Penjualan bruto', $this->money($snapshot['gross_sales']), $width);
        $this->row($lines, 'Diskon', $this->money(-$snapshot['discounts']), $width);
        $this->row($lines, 'Retur', $this->money(-$snapshot['refunds']), $width);
        $lines[] = $single;
        $this->row($lines, 'Penjualan neto', $this->money($snapshot['net_sales']), $width);

        $this->section($lines, 'RINCIAN PEMBAYARAN', $width);
        $collected = 0.0;
        foreach ($snapshot['payments'] as $payment) {
            $this->row($lines, (string) $payment['name'], $this->money($payment['received']), $width);
            if ($payment['refunded'] > 0) {
                $this->row($lines, '  Retur', $this->money(-$payment['refunded']), $width);
            }
            $collected += $payment['received'] - $payment['refunded'];
        }
        if ($snapshot['payments'] === []) {
            $lines[] = 'Belum ada pembayaran';
        }
        $lines[] = $single;
        $this->row($lines, 'Total pembayaran', $this->money($collected), $width);

        $this->section($lines, 'REKONSILIASI KAS', $width);
        $this->row($lines, 'Modal awal', $this->money($snapshot['opening_cash']), $width);
        $this->row($lines, '+ Penjualan tunai', $this->money($snapshot['cash_sales']), $width);
        $this->row($lines, '+ Kas masuk', $this->money($snapshot['cash_in']), $width);
        $this->row($lines, '- Kas keluar', $this->money(-$snapshot['cash_out']), $width);
        $this->row($lines, '- Retur tunai', $this->money(-$snapshot['cash_refunds']), $width);
        $lines[] = $single;
        $this->row($lines, 'Kas seharusnya', $this->money($snapshot['expected_cash']), $width);
        $this->row($lines, 'Kas dihitung', $this->money($counted), $width);
        $lines[] = $single;
        $variance = $this->money($difference);
        if ((int) round($difference) > 0) {
            $variance = '+'.$variance;
        }
        $this->row($lines, 'Selisih', $variance, $width);

        $this->section($lines, 'AUDIT', $width);
        $this->row($lines, 'Invoice Pertama', (string) ($snapshot['first_invoice'] ?? '-'), $width);
        $this->row($lines, 'Invoice Terakhir', (string) ($snapshot['last_invoice'] ?? '-'), $width);
        $this->row($lines, 'Total Transaksi', (string) $snapshot['transaction_count'], $width);
        $this->row($lines, 'Transaksi Batal', (string) $snapshot['voided_count'], $width);
        if (filled($notes)) {
            $lines[] = '';
            foreach (explode("\n", wordwrap($this->ascii('Catatan: '.$notes), $width, "\n", true)) as $line) {
                $lines[] = $line;
            }
        }

        $lines[] = $double;
        if ($closed) {
            $this->center($lines, 'SHIFT BERHASIL DITUTUP', $width);
            $this->center($lines, 'TERIMA KASIH, SELAMAT ISTIRAHAT', $width);
        } else {
            $this->center($lines, 'CEK STRUK - BELUM DITUTUP', $width);
        }
        $lines[] = $double;

        $report['receipt_text'] = implode("\n", $lines);

        return $report;
    }

    /**
     * Centered lines are padded with spaces instead of relying on ESC/POS
     * alignment, which some Bluetooth printers ignore.
     *
     * @param  list<string>  $lines
     */
    private function center(array &$lines, string $text, int $width): void
    {
        $text = trim($this->ascii($text));
        if ($text === '') {
            return;
        }
        foreach (explode("\n", wordwrap($text, $width, "\n", true)) as $line) {
            $lines[] = str_repeat(' ', intdiv($width - strlen($line), 2)).$line;
        }
    }

    /**
     * Label on the left, value right-aligned. A pair too long for one line puts
     * the value right-aligned on the line below the label.
     *
     * @param  list<string>  $lines
     */
    private function row(array &$lines, string $label, string $value, int $width): void
    {
        $label = $this->ascii($label);
        $value = $this->ascii($value);
        if (strlen($label) + 1 + strlen($value) <= $width) {
            $lines[] = $label.str_repeat(' ', $width - strlen($label) - strlen($value)).$value;

            return;
        }
        foreach (explode("\n", wordwrap($label, $width, "\n", true)) as $line) {
            $lines[] = $line;
        }
        foreach (explode("\n", wordwrap($value, $width, "\n", true)) as $line) {
            $lines[] = str_pad($line, $width, ' ', STR_PAD_LEFT);
        }
    }

    /** @param  list<string>  $lines */
    private function section(array &$lines, string $title, int $width): void
    {
        $lines[] = '';
        $lines[] = substr('[ '.$title.' ]', 0, $width);
    }

    private function money(float $amount): string
    {
        $rounded = (int) round($amount);
        $formatted = number_format(abs($rounded), 0, ',', '.');

        return $rounded < 0 ? '-'.$formatted : $formatted;
    }

    private function dateTime(string $iso, int $offset): string
    {
        return Carbon::parse($iso)->utc()->addMinutes($offset)->format('d-m-Y H:i').' '.StoreTimezone::abbreviation($offset);
    }

    private function ascii(string $text): string
    {
        return (string) preg_replace('/[^\x20-\x7E]/', '?', $text);
    }
}
