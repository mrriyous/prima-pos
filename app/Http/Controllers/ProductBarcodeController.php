<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductBarcodeRequest;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Services\Catalog\ProductBarcodeService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProductBarcodeController extends Controller
{
    public function __construct(private readonly ProductBarcodeService $barcodes) {}

    public function store(SaveProductBarcodeRequest $request, Product $product): RedirectResponse
    {
        $data = $request->barcodeData();
        $barcode = $this->barcodes->create($product->units()->findOrFail($data['product_unit_id']), [
            'barcode' => (string) ($data['barcode'] ?? ''),
            'label' => $data['label'],
            'is_primary' => $data['is_primary'],
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Barcode {$barcode->barcode} ditambahkan ke {$barcode->unit->name}."]);

        return to_route('products.edit', [$product, 'tab' => 'barcodes']);
    }

    public function update(SaveProductBarcodeRequest $request, Product $product, ProductBarcode $barcode): RedirectResponse
    {
        $this->barcodes->update($barcode, $request->barcodeData());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Barcode {$barcode->barcode} disimpan."]);

        return to_route('products.edit', [$product, 'tab' => 'barcodes']);
    }

    public function destroy(Product $product, ProductBarcode $barcode): RedirectResponse
    {
        $this->barcodes->delete($barcode);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Barcode {$barcode->barcode} dihapus."]);

        return to_route('products.edit', [$product, 'tab' => 'barcodes']);
    }
}
