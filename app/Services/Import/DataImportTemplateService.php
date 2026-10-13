<?php

namespace App\Services\Import;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

class DataImportTemplateService
{
    private const PRODUCT_HEADERS = [
        'SKU', 'NAMA', 'BARCODE', 'KODE KATEGORI', 'NAMA KATEGORI', 'SATUAN',
        'SATUAN SINGKAT', 'ISI SATUAN', 'HARGA MODAL', 'HARGA JUAL ECER',
        'HARGA JUAL GROSIR', 'STOK MINIMUM', 'STOK DECIMAL', 'STATUS',
    ];

    private const PRODUCT_EXAMPLES = [
        ['CONTOH-001', 'Kopi Bubuk 200 gr', '899000000001', 'CTH-MIN', 'Kategori Contoh Minuman', 'Pcs', 'PCS', 1, 18000, 22000, 21000, 5, 'Tidak', 'Ya'],
        ['CONTOH-001', 'Kopi Bubuk 200 gr', '899000000011', 'CTH-MIN', 'Kategori Contoh Minuman', 'Dus', 'DUS', 12, 18000, 250000, 240000, 5, 'Tidak', 'Ya'],
        ['CONTOH-002', 'Gula Pasir', '899000000002', 'CTH-SMB', 'Kategori Contoh Sembako', 'Kilogram', 'KG', 1, 15000, 17500, 16500, 10, 'Ya', 'Ya'],
        ['CONTOH-003', 'Air Mineral 600 ml', '899000000003', 'CTH-MIN', 'Kategori Contoh Minuman', 'Botol', 'BTL', 1, 2500, 4000, 3500, 24, 'Tidak', 'Ya'],
        ['CONTOH-003', 'Air Mineral 600 ml', '899000000013', 'CTH-MIN', 'Kategori Contoh Minuman', 'Karton', 'KRT', 24, 2500, 90000, 85000, 24, 'Tidak', 'Ya'],
    ];

    private const STOCK_HEADERS = [
        'SKU', 'NAMA', 'BARCODE', 'SATUAN', 'QTY', 'ISI/SATUAN',
        'MODAL/SATUAN', 'JUAL ECER/SATUAN', 'JUAL GROSIR/SATUAN',
    ];

    private const STOCK_EXAMPLES = [
        ['STOK-001', 'Kopi Bubuk 200 gr', '899100000001', 'PCS', 0, 1, 18000, 22000, 21000],
        ['STOK-001', 'Kopi Bubuk 200 gr', '899100000011', 'DUS', 5, 12, 210000, 250000, 240000],
        ['STOK-002', 'Air Mineral 600 ml', '899100000002', 'DUS', 10, 12, 48000, 60000, 57000],
        ['STOK-003', 'Gula Pasir', '', 'KG', 15, 1, 15000, 17500, 16500],
    ];

    public function productTemplate(): string
    {
        $path = $this->temporaryPath('produk');
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $this->configure($sheet, 'Produk', [18, 34, 20, 18, 24, 20, 20, 18, 16, 20, 22, 18, 18, 16]);
        $writer->addRow(Row::fromValues(self::PRODUCT_HEADERS));
        foreach (self::PRODUCT_EXAMPLES as $example) {
            $writer->addRow(Row::fromValues($example));
        }
        $sheet->setAutoFilter(new AutoFilter(0, 1, count(self::PRODUCT_HEADERS) - 1, count(self::PRODUCT_EXAMPLES) + 1));
        $writer->close();

        return $path;
    }

    public function openingStockTemplate(): string
    {
        $path = $this->temporaryPath('stok-awal');
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet();
        $this->configure($sheet, 'Stok Awal', [18, 34, 20, 16, 14, 18, 20, 22, 24]);
        $writer->addRow(Row::fromValues(self::STOCK_HEADERS));
        foreach (self::STOCK_EXAMPLES as $example) {
            $writer->addRow(Row::fromValues($example));
        }
        $sheet->setAutoFilter(new AutoFilter(0, 1, count(self::STOCK_HEADERS) - 1, count(self::STOCK_EXAMPLES) + 1));
        $writer->close();

        return $path;
    }

    /** @param list<float> $widths */
    private function configure(Sheet $sheet, string $name, array $widths): void
    {
        $sheet->setName($name);
        $sheet->setSheetView(new SheetView(showGridLines: true, freezeRow: 1));
        foreach ($widths as $index => $width) {
            $sheet->setColumnWidth($width, $index + 1);
        }
    }

    private function temporaryPath(string $name): string
    {
        return sys_get_temp_dir().'/prima-pos-'.$name.'-'.bin2hex(random_bytes(6)).'.xlsx';
    }
}
