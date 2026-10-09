<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLabelPrintBatchRequest;
use App\Http\Resources\LabelPrintBatchResource;
use App\Http\Resources\LabelUnitResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\ProductCategoryOptionResource;
use App\Models\LabelPrintBatch;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Services\Catalog\LabelPrintingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class LabelPrintingController extends Controller
{
    public function __construct(private readonly LabelPrintingService $labelPrinting) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'regex:/^(all|[0-9]+)$/'],
            'history_search' => ['nullable', 'string', 'max:100'],
            'history_type' => ['nullable', 'in:all,product_barcode,shelf_price,product_info'],
            'unit' => ['nullable', 'integer'],
            'products' => ['nullable', 'array', 'max:100'],
            'products.*' => ['integer'],
        ]);
        $productIds = array_values(array_map('intval', $filters['products'] ?? []));
        $labelRelations = ['product.category', 'barcodes', 'resolvablePrices'];

        $units = ProductUnit::query()
            ->with($labelRelations)
            ->available()
            ->search($filters['search'] ?? null)
            ->inCategory($filters['category'] ?? null)
            ->ofProducts($productIds)
            ->when(isset($filters['unit']), fn (Builder $query) => $query->whereKey((int) $filters['unit']))
            ->orderByProductName()
            ->paginate(15, ['*'], 'product_page')
            ->withQueryString();
        $preselectedUnits = $productIds === [] ? collect() : ProductUnit::query()
            ->with($labelRelations)
            ->available()
            ->defaultForSale()
            ->ofProducts($productIds)
            ->get();

        $history = LabelPrintBatch::query()
            ->with(['createdBy', 'reprintOf', 'items'])
            ->search($filters['history_search'] ?? null)
            ->ofType($filters['history_type'] ?? null)
            ->latest('generated_at')
            ->paginate(15, ['*'], 'history_page')
            ->withQueryString();

        return Inertia::render('label-printing/Index', [
            'units' => Paginated::make($units, LabelUnitResource::class),
            'preselectedUnits' => LabelUnitResource::collection($preselectedUnits)->resolve($request),
            'history' => Paginated::make($history, LabelPrintBatchResource::class),
            'filters' => $filters,
            'categories' => ProductCategoryOptionResource::collection(
                ProductCategory::query()->active()->ordered()->get()
            )->resolve($request),
            'labelTypes' => LabelPrintBatch::typeOptions(),
            'templates' => LabelPrintBatch::templateOptions(),
        ]);
    }

    public function store(StoreLabelPrintBatchRequest $request): JsonResponse
    {
        $batch = $this->labelPrinting->create($request->user(), $request->batchData());

        return (new LabelPrintBatchResource($batch))->response()->setStatusCode(201);
    }

    public function reprint(Request $request, LabelPrintBatch $labelPrintBatch): JsonResponse
    {
        $batch = $this->labelPrinting->reprint($request->user(), $labelPrintBatch);

        return (new LabelPrintBatchResource($batch))->response()->setStatusCode(201);
    }

    public function print(LabelPrintBatch $labelPrintBatch): View
    {
        $labelPrintBatch->load(['items', 'createdBy']);

        return view('label-printing.print', [
            'batch' => $labelPrintBatch,
            'labels' => $labelPrintBatch->printSheet(),
            'template' => LabelPrintingService::TEMPLATES[$labelPrintBatch->template],
        ]);
    }
}
