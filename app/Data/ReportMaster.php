<?php

namespace App\Data;

use App\Contracts\Reports\ReportContract;
use App\Services\Sales\Reports\GrossProfitReport;
use App\Services\Sales\Reports\ReturnsAndVoidsReport;
use App\Services\Sales\Reports\SalesByPaymentMethodReport;
use App\Services\Sales\Reports\SalesByProductReport;
use App\Services\Sales\Reports\SalesSummaryReport;
use App\Services\Shifts\Reports\ShiftCashReport;

final class ReportMaster
{
    public const CATEGORY_SALES = 'sales';

    public const CATEGORY_FINANCE = 'finance';

    public const CATEGORY_OPERATIONS = 'operations';

    /**
     * @return list<array{slug: string, title: string, description: string, category: string, icon: string, service: class-string<ReportContract>}>
     */
    public static function all(): array
    {
        return [
            [
                'slug' => 'sales-summary',
                'title' => 'Ringkasan Penjualan',
                'description' => 'Penjualan bruto, diskon, retur, dan penjualan neto per hari.',
                'category' => self::CATEGORY_SALES,
                'icon' => 'TrendingUp',
                'service' => SalesSummaryReport::class,
            ],
            [
                'slug' => 'sales-by-product',
                'title' => 'Penjualan per Produk',
                'description' => 'Produk terlaris berdasarkan kuantitas dasar dan omzet neto.',
                'category' => self::CATEGORY_SALES,
                'icon' => 'Package',
                'service' => SalesByProductReport::class,
            ],
            [
                'slug' => 'sales-by-payment-method',
                'title' => 'Penjualan per Metode Pembayaran',
                'description' => 'Penerimaan, pengembalian dana, dan nilai neto setiap metode.',
                'category' => self::CATEGORY_SALES,
                'icon' => 'CreditCard',
                'service' => SalesByPaymentMethodReport::class,
            ],
            [
                'slug' => 'gross-profit',
                'title' => 'Laba Kotor',
                'description' => 'Penjualan neto, HPP neto, laba kotor, dan margin per hari.',
                'category' => self::CATEGORY_FINANCE,
                'icon' => 'BadgeDollarSign',
                'service' => GrossProfitReport::class,
            ],
            [
                'slug' => 'returns-and-voids',
                'title' => 'Retur dan Pembatalan',
                'description' => 'Nilai, jumlah, alasan, dan dokumen retur maupun pembatalan.',
                'category' => self::CATEGORY_OPERATIONS,
                'icon' => 'Undo2',
                'service' => ReturnsAndVoidsReport::class,
            ],
            [
                'slug' => 'shift-cash',
                'title' => 'Ringkasan Shift dan Kas',
                'description' => 'Kas seharusnya, kas terhitung, dan selisih Shift yang ditutup.',
                'category' => self::CATEGORY_OPERATIONS,
                'icon' => 'WalletCards',
                'service' => ShiftCashReport::class,
            ],
        ];
    }

    /** @return list<array{key: string, label: string}> */
    public static function categories(): array
    {
        return [
            ['key' => self::CATEGORY_SALES, 'label' => 'Penjualan'],
            ['key' => self::CATEGORY_FINANCE, 'label' => 'Keuangan'],
            ['key' => self::CATEGORY_OPERATIONS, 'label' => 'Operasional'],
        ];
    }

    /** @return array{slug: string, title: string, description: string, category: string, icon: string, service: class-string<ReportContract>}|null */
    public static function find(string $slug): ?array
    {
        foreach (self::all() as $report) {
            if ($report['slug'] === $slug) {
                return $report;
            }
        }

        return null;
    }
}
