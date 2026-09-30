<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductCategoryRequest;
use App\Http\Requests\UpdateProductCategoryRequest;
use App\Http\Resources\Paginated;
use App\Http\Resources\ProductCategoryOptionResource;
use App\Http\Resources\ProductCategoryResource;
use App\Models\ProductCategory;
use App\Services\Catalog\ProductCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductCategoryController extends Controller
{
    public function __construct(private readonly ProductCategoryService $categories) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'parent' => ['nullable', 'regex:/^(none|[0-9]+)$/'],
        ]);

        $paginator = ProductCategory::query()
            ->with('parent:id,name,code')
            ->withCount(['products', 'children'])
            ->search($filters['search'] ?? null)
            ->underParent($filters['parent'] ?? null)
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('product-categories/Index', [
            'categories' => Paginated::make($paginator, ProductCategoryResource::class),
            'filters' => ['search' => $filters['search'] ?? '', 'parent' => $filters['parent'] ?? null],
            'parentOptions' => ProductCategoryOptionResource::collection(
                ProductCategory::query()->orderBy('name')->get()
            )->resolve($request),
            'parentFilterOptions' => ProductCategoryOptionResource::collection(
                ProductCategory::query()->withChildren()->ordered()->get()
            )->resolve($request),
        ]);
    }

    public function store(StoreProductCategoryRequest $request): JsonResponse|RedirectResponse
    {
        $category = $this->categories->create($request->user(), $request->categoryData());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Kategori berhasil ditambahkan.',
                'category' => (new ProductCategoryOptionResource($category))->resolve($request),
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori berhasil ditambahkan.']);

        return to_route('product-categories.index');
    }

    public function update(UpdateProductCategoryRequest $request, ProductCategory $productCategory): RedirectResponse
    {
        $this->categories->update($request->user(), $productCategory, $request->categoryData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori berhasil diperbarui.']);

        return to_route('product-categories.index');
    }

    public function destroy(Request $request, ProductCategory $productCategory): RedirectResponse
    {
        $this->categories->delete($request->user(), $productCategory);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori berhasil dihapus.']);

        return to_route('product-categories.index');
    }
}
