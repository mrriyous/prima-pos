<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkProductRequest;
use App\Http\Requests\BulkProductStatusRequest;
use App\Http\Requests\SaveProductRequest;
use App\Http\Resources\Paginated;
use App\Http\Resources\ProductCategoryOptionResource;
use App\Http\Resources\ProductFormResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(private readonly ProductCatalogService $catalog) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'regex:/^(none|[0-9]+)$/'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $paginator = Product::query()
            ->with(['category', 'defaultSaleUnit.barcodes', 'defaultSaleUnit.prices'])
            ->search($filters['search'] ?? null)
            ->inCategory($filters['category'] ?? null)
            ->withStatus($filters['status'] ?? null)
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();
        if ($paginator->isEmpty() && $paginator->currentPage() > 1) {
            return to_route('products.index', [...$filters, 'page' => $paginator->lastPage()]);
        }

        return Inertia::render('products/Index', [
            'products' => Paginated::make($paginator, ProductResource::class),
            'filters' => $filters,
            'categories' => $this->categories(),
            'statusOptions' => Product::statusFilterOptions(),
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
            'product' => ProductFormResource::make($product)->resolve(),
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

    public function bulkStatus(BulkProductStatusRequest $request): RedirectResponse
    {
        $active = $request->boolean('is_active');
        $count = $this->catalog->setActive($request->productIds(), $active);
        $message = match (true) {
            $count === 0 => $active ? 'Produk yang dipilih sudah aktif.' : 'Produk yang dipilih sudah nonaktif.',
            $active => "{$count} produk diaktifkan dan kembali muncul di kasir.",
            default => "{$count} produk dinonaktifkan dan tidak lagi muncul di kasir.",
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function bulkDestroy(BulkProductRequest $request): RedirectResponse
    {
        $count = $this->catalog->deleteMany($request->productIds());
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} produk dihapus dan tidak lagi muncul di kasir."]);

        return back();
    }

    /** @return array<int, array<string, mixed>> */
    private function categories(): array
    {
        return ProductCategoryOptionResource::collection(ProductCategory::query()->active()->ordered()->get())->resolve();
    }
}
