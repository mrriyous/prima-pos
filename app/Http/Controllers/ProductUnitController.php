<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductUnitRequest;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Catalog\ProductUnitService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProductUnitController extends Controller
{
    public function __construct(private readonly ProductUnitService $units) {}

    public function store(SaveProductUnitRequest $request, Product $product): RedirectResponse
    {
        $data = $request->unitData();
        $unit = $this->units->create($product, $data);
        $message = isset($data['barcode'])
            ? "Satuan {$unit->name} ditambahkan beserta barcode {$data['barcode']}."
            : "Satuan {$unit->name} ditambahkan.";
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('products.edit', [$product, 'tab' => 'units']);
    }

    public function update(SaveProductUnitRequest $request, Product $product, ProductUnit $unit): RedirectResponse
    {
        $this->units->update($unit, $request->unitData());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Satuan {$unit->name} disimpan."]);

        return to_route('products.edit', [$product, 'tab' => 'units']);
    }

    public function destroy(Product $product, ProductUnit $unit): RedirectResponse
    {
        $this->units->delete($unit);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Satuan {$unit->name} dihapus."]);

        return to_route('products.edit', [$product, 'tab' => 'units']);
    }
}
