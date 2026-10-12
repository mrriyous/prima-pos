<?php

namespace App\Services\Import;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Reader;

class SpreadsheetReader
{
    /**
     * @return array<string, list<array{row: int, values: list<mixed>}>>
     */
    public function read(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $rows = [];
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $rows[] = [
                        'row' => $number,
                        'values' => array_values(array_map($this->cellValue(...), $row->cells)),
                    ];
                }
                $sheets[$sheet->getName()] = $rows;
            }
        } finally {
            $reader->close();
        }

        return $sheets;
    }

    private function cellValue(Cell $cell): mixed
    {
        $value = $cell instanceof Cell\FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return is_string($value) ? trim($value) : $value;
    }
}
