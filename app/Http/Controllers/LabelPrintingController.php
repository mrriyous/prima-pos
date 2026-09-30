<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLabelPrintBatchRequest;
use App\Http\Resources\LabelPrintBatchResource;
use App\Models\CashierShift;
use App\Models\LabelPrintBatch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Services\Catalog\LabelPrintingService;
use App\Support\Code128Barcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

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

        $unitsQuery = ProductUnit::query()
            ->with(['product.category', 'barcodes', 'prices'])
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->orderBy(
                Product::select('name')->whereColumn('products.id', 'product_units.product_id')
            )
            ->orderBy('name');
        $unitsQuery->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('abbreviation', 'like', $like)
                    ->orWhereHas('product', fn ($product) => $product
                        ->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like))
                    ->orWhereHas('barcodes', fn ($barcode) => $barcode->where('barcode', 'like', $like));
            });
        });
        $unitsQuery->when(
            isset($filters['category']) && $filters['category'] !== 'all',
            fn ($query) => $query->whereHas('product', fn ($product) => $product->where('product_category_id', (int) $filters['category']))
        );
        if (isset($filters['unit'])) {
            $unitsQuery->whereKey((int) $filters['unit']);
        }
        if ($productIds !== []) {
            $unitsQuery->whereIn('product_id', $productIds);
        }

        $units = $unitsQuery->paginate(15, ['*'], 'product_page')->withQueryString();
        $unitRows = $units->getCollection()->map(fn (ProductUnit $unit): array => $this->presentUnit($unit));
        $preselectedUnits = $productIds === [] ? [] : ProductUnit::query()
            ->with(['product.category', 'barcodes', 'prices'])
            ->where('is_active', true)
            ->where('is_default_sale_unit', true)
            ->whereIn('product_id', $productIds)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->get()
            ->map(fn (ProductUnit $unit): array => $this->presentUnit($unit))
            ->values()
            ->all();

        $historyQuery = LabelPrintBatch::query()
            ->with(['createdBy', 'reprintOf', 'items'])
            ->latest('generated_at');
        $historyQuery->when($filters['history_search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('batch_number', 'like', $like)
                    ->orWhereHas('items', fn ($item) => $item
                        ->where('product_name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('barcode', 'like', $like));
            });
        });
        $historyQuery->when(
            isset($filters['history_type']) && $filters['history_type'] !== 'all',
            fn ($query) => $query->where('label_type', $filters['history_type'])
        );
        $history = $historyQuery->paginate(15, ['*'], 'history_page')->withQueryString();
        $historyRows = LabelPrintBatchResource::collection($history->getCollection())->resolve($request);

        return Inertia::render('label-printing/Index', [
            'units' => [
                'data' => $unitRows,
                'links' => $units->linkCollection(),
                'from' => $units->firstItem(),
                'to' => $units->lastItem(),
                'total' => $units->total(),
            ],
            'preselectedUnits' => $preselectedUnits,
            'history' => [
                'data' => $historyRows,
                'links' => $history->linkCollection(),
                'from' => $history->firstItem(),
                'to' => $history->lastItem(),
                'total' => $history->total(),
            ],
            'filters' => $filters,
            'categories' => ProductCategory::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'name', 'code'])
                ->map(fn (ProductCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'code' => $category->code,
                    'option_label' => $category->option_label,
                ])
                ->values(),
            'labelTypes' => [
                ['value' => LabelPrintBatch::TYPE_PRODUCT_BARCODE, 'label' => 'Barcode produk', 'description' => 'Nama, harga, unit, dan barcode yang dapat dipindai.'],
                ['value' => LabelPrintBatch::TYPE_SHELF_PRICE, 'label' => 'Harga rak', 'description' => 'Harga besar dan identitas produk untuk rak toko.'],
                ['value' => LabelPrintBatch::TYPE_PRODUCT_INFO, 'label' => 'Informasi produk', 'description' => 'Nama, SKU, unit, dan informasi ringkas produk.'],
            ],
            'templates' => collect(LabelPrintingService::TEMPLATES)->map(fn (array $template, string $value): array => [
                'value' => $value,
                'label' => $template['label'],
                'width' => $template['width'],
                'height' => $template['height'],
                'page' => $template['page'],
            ])->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function presentUnit(ProductUnit $unit): array
    {
        $barcode = $unit->activeBarcode();
        $price = $unit->activeRetailPrice();

        return [
            'id' => $unit->id,
            'product_id' => $unit->product_id,
            'product_name' => $unit->product->name,
            'sku' => $unit->product->sku,
            'category' => $unit->product->category?->name,
            'unit_name' => $unit->name,
            'unit_abbreviation' => $unit->abbreviation,
            'barcode' => $barcode?->barcode,
            'sale_price' => $price === null ? null : (float) $price->amount,
            'sale_price_formatted' => $price === null ? '—' : CashierShift::formatRupiah($price->amount),
        ];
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
        $labels = [];
        foreach ($labelPrintBatch->items as $item) {
            $barcode = null;
            if ($item->barcode) {
                try {
                    $barcode = Code128Barcode::encode($item->barcode);
                } catch (InvalidArgumentException) {
                    $barcode = null;
                }
            }

            for ($copy = 0; $copy < $item->quantity; $copy++) {
                $labels[] = ['item' => $item, 'barcode_graphic' => $barcode];
            }
        }

        return view('label-printing.print', [
            'batch' => $labelPrintBatch,
            'labels' => $labels,
            'template' => LabelPrintingService::TEMPLATES[$labelPrintBatch->template],
        ]);
    }
}
