<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductRequest;
use App\Models\CashierShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(private readonly ProductCatalogService $catalog) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'regex:/^(none|[0-9]+)$/'],
        ]);

        $query = Product::query()
            ->with(['category', 'units.barcodes', 'units.prices', 'inventoryBalances'])
            ->orderBy('name');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhereHas('barcodes', fn ($barcodes) => $barcodes->where('barcode', 'like', $like))
                    ->orWhereHas('category', fn ($category) => $category
                        ->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like));
            });
        });
        $query->when($filters['category'] ?? null, function ($query, string $category): void {
            if ($category === 'none') {
                $query->whereNull('product_category_id');

                return;
            }
            $query->where('product_category_id', (int) $category);
        });

        $paginator = $query->paginate(15)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (Product $product): array => $this->present($product));

        return Inertia::render('products/Index', [
            'products' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => $filters,
            'categories' => $this->categories(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/Form', ['product' => null, 'categories' => $this->categories()]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $product = $this->catalog->create($request->productData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produk berhasil ditambahkan.']);

        return to_route('products.edit', $product);
    }

    public function edit(Product $product): Response
    {
        $product->load(['units.barcodes', 'units.prices']);

        return Inertia::render('products/Form', [
            'categories' => $this->categories(),
            'product' => [
                'id' => $product->id, 'name' => $product->name, 'sku' => $product->sku,
                'cost_price' => (float) $product->cost_price,
                'product_category_id' => $product->product_category_id, 'minimum_stock' => (float) $product->minimum_stock,
                'is_active' => $product->is_active,
                'units' => $product->units->map(function (ProductUnit $unit): array {
                    $price = $unit->activeRetailPrice();

                    return [
                        'id' => $unit->id, 'name' => $unit->name, 'abbreviation' => $unit->abbreviation,
                        'conversion_quantity' => (float) $unit->conversion_quantity,
                        'price' => (float) ($price ? $price->amount : 0),
                        'barcode' => $unit->barcodes->isNotEmpty() ? $unit->barcodes->first()->barcode : '',
                        'is_base_unit' => $unit->is_base_unit, 'is_default_sale_unit' => $unit->is_default_sale_unit,
                        'is_default_purchase_unit' => $unit->is_default_purchase_unit,
                    ];
                }),
            ],
        ]);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        $this->catalog->update($product, $request->productData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perubahan produk berhasil disimpan.']);

        return to_route('products.edit', $product);
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->catalog->delete($product);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produk dihapus dan tidak lagi muncul di kasir.']);

        return to_route('products.index');
    }

    /** @return array<string, mixed> */
    private function present(Product $product): array
    {
        $saleUnit = $product->units->firstWhere('is_default_sale_unit', true)
            ?? $product->units->firstWhere('is_base_unit', true)
            ?? $product->units->first();
        $price = $saleUnit?->prices->firstWhere('price_type', 'retail');
        $barcode = $saleUnit?->barcodes->first()?->barcode ?: $product->barcode;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $barcode,
            'category' => $product->category?->name,
            'category_code' => $product->category?->code,
            'sale_unit' => $saleUnit?->name,
            'sale_price' => (float) ($price?->amount ?? $product->selling_price),
            'sale_price_formatted' => CashierShift::formatRupiah($price?->amount ?? $product->selling_price),
            'minimum_stock' => (float) $product->minimum_stock,
            'is_active' => $product->is_active,
            'status_label' => $product->status_label,
            'stock' => (float) $product->inventoryBalances->sum('quantity'),
            'cost_price' => (float) $product->cost_price,
            'cost_price_formatted' => CashierShift::formatRupiah($product->cost_price),
            'average_cost' => (float) $product->average_cost_price,
            'average_cost_formatted' => CashierShift::formatRupiah($product->average_cost_price),
            'stock_value' => (float) $product->inventoryBalances->sum('stock_value'),
            'stock_value_formatted' => CashierShift::formatRupiah($product->inventoryBalances->sum('stock_value')),
            'barcode_display' => $barcode ?: '—',
            'category_display' => $product->category?->name ?: 'Tanpa kategori',
        ];
    }

    /** @return array<int, array{id: int, name: string, code: string}> */
    private function categories(): array
    {
        return ProductCategory::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (ProductCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'code' => $category->code,
                'option_label' => $category->option_label,
            ])
            ->all();
    }
}
