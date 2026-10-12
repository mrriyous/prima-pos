<?php

namespace App\Services\Import;

use App\Models\DataImport;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class DataImportProcessor
{
    public function __construct(
        private readonly ProductDataImportService $products,
        private readonly OpeningStockDataImportService $openingStock,
    ) {}

    /** @return array{total: int, successful: int, reference?: string} */
    public function process(DataImport $import, User $user): array
    {
        $path = Storage::disk('local')->path($import->stored_path);

        return $import->type === DataImport::TYPE_PRODUCTS
            ? $this->products->import($user, $path)
            : $this->openingStock->import($import, $user, $path);
    }
}
