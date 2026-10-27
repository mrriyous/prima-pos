<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use SplFileObject;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryExportService
{
    /**
     * Streams the filtered stock table as CSV. Uses a semicolon delimiter, decimal commas,
     * and a UTF-8 BOM so Excel with Indonesian regional settings opens it in columns.
     *
     * @param  array{search: string|null, category: string|null, status: string, sort: string, direction: string}  $filters
     */
    public function download(array $filters): StreamedResponse
    {
        return response()->streamDownload(function () use ($filters): void {
            $output = new SplFileObject('php://output', 'w');
            $output->fwrite("\xEF\xBB\xBF");
            $output->fputcsv(['SKU', 'Produk', 'Kategori', 'Lokasi', 'Stok', 'Satuan', 'Stok minimum', 'Status', 'Nilai per unit', 'Nilai stok'], ';');

            foreach (InventoryBalance::query()->listed($filters)->lazy(500) as $balance) {
                $output->fputcsv([
                    $balance->product->sku,
                    $balance->product->name,
                    $balance->product->category_label,
                    $balance->location->name,
                    self::number($balance->quantity, 4),
                    $balance->product->unit,
                    self::number($balance->product->minimum_stock, 4),
                    $balance->stock_status_label,
                    self::number($balance->average_cost, 2),
                    self::number($balance->stock_value, 2),
                ], ';');
            }
        }, 'stok-produk-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Plain decimal-comma number without thousands separators, trimmed of trailing zeros. */
    private static function number(float|int|string|null $value, int $decimals): string
    {
        return rtrim(rtrim(number_format((float) ($value ?? 0), $decimals, ',', ''), '0'), ',');
    }
}
