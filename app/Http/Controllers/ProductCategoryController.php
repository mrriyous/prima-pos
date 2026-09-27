<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductCategoryRequest;
use App\Http\Requests\UpdateProductCategoryRequest;
use App\Models\ProductCategory;
use App\Models\User;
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
        ]);

        $query = ProductCategory::query()
            ->with('parent:id,name,code')
            ->withCount(['products', 'children'])
            ->orderBy('name');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('parent', fn ($parent) => $parent->where('name', 'like', $like));
            });
        });

        $paginator = $query->paginate(15)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (ProductCategory $category): array => [
            'id' => $category->id,
            'name' => $category->name,
            'code' => $category->code,
            'parent_id' => $category->parent_id,
            'parent_name' => $category->parent?->name,
            'description' => $category->description,
            'products_count' => $category->products_count,
            'children_count' => $category->children_count,
        ]);

        return Inertia::render('product-categories/Index', [
            'categories' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => ['search' => $filters['search'] ?? ''],
            'parentOptions' => ProductCategory::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->map(fn (ProductCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'code' => $category->code,
                    'parent_label' => $category->parent_label,
                ])
                ->values(),
        ]);
    }

    public function store(StoreProductCategoryRequest $request): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        /** @var array{name: string, code: string, parent_id?: int|null, description?: string|null} $data */
        $data = $request->validated();
        $category = $this->categories->create($actor, $data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Kategori berhasil ditambahkan.',
                'category' => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'code' => $category->code,
                    'option_label' => $category->option_label,
                ],
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori berhasil ditambahkan.']);

        return to_route('product-categories.index');
    }

    public function update(UpdateProductCategoryRequest $request, ProductCategory $productCategory): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        /** @var array{name: string, code: string, parent_id?: int|null, description?: string|null} $data */
        $data = $request->validated();
        $this->categories->update($actor, $productCategory, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori berhasil diperbarui.']);

        return to_route('product-categories.index');
    }

    public function destroy(ProductCategory $productCategory): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->categories->delete($actor, $productCategory);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori berhasil dihapus.']);

        return to_route('product-categories.index');
    }
}
