<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\IssueStockRequest;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stock' => ['nullable', 'in:all,low,out'],
        ]);
        $stockFilter = $filters['stock'] ?? 'all';

        $query = InventoryBalance::query()
            ->select('inventory_balances.*')
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->whereNull('products.deleted_at')
            ->with([
                'location',
                'product.units' => fn ($units) => $units
                    ->where('is_active', true)
                    ->orderByDesc('is_base_unit')
                    ->orderBy('conversion_quantity')
                    ->orderBy('name'),
            ])
            ->orderBy('products.name');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('products.name', 'like', $like)
                    ->orWhere('products.sku', 'like', $like)
                    ->orWhere('products.barcode', 'like', $like)
                    ->orWhereExists(function ($barcodes) use ($like): void {
                        $barcodes->selectRaw('1')
                            ->from('product_barcodes')
                            ->whereColumn('product_barcodes.product_id', 'products.id')
                            ->whereNull('product_barcodes.deleted_at')
                            ->where('product_barcodes.barcode', 'like', $like);
                    });
            });
        });

        if ($stockFilter === 'low') {
            $query->whereColumn('inventory_balances.quantity', '<=', 'products.minimum_stock');
        } elseif ($stockFilter === 'out') {
            $query->where('inventory_balances.quantity', '<=', 0);
        }

        $paginator = $query->paginate(15)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (InventoryBalance $balance): array => $this->presentBalance($balance));

        $lowStockQuery = InventoryBalance::query()
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->whereNull('products.deleted_at')
            ->where('products.is_active', true)
            ->whereColumn('inventory_balances.quantity', '<=', 'products.minimum_stock');

        return Inertia::render('inventory/Index', [
            'balances' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'stock' => $stockFilter,
            ],
            'stats' => [
                'product_count' => InventoryBalance::query()->count(),
                'total_value' => (float) InventoryBalance::query()->sum('stock_value'),
                'low_stock_count' => (clone $lowStockQuery)->count(),
            ],
        ]);
    }

    public function movements(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:all,receipt,issue,count,sale,sale_return,opening'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $type = $filters['type'] ?? 'all';

        $query = InventoryTransaction::query()
            ->with(['lines.product', 'lines.productUnit', 'user'])
            ->latest('occurred_at')
            ->latest('id');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('transaction_number', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like))
                    ->orWhereHas('lines.product', fn ($product) => $product
                        ->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('barcode', 'like', $like));
            });
        });

        $query->when($type !== 'all', function ($query) use ($type): void {
            $types = match ($type) {
                'receipt' => ['stock_receipt', 'purchase_receipt'],
                'issue' => ['stock_issue'],
                'count' => ['stock_count'],
                'sale' => ['sale'],
                'sale_return' => ['sale_return', 'sale_void'],
                'opening' => ['opening_balance'],
                default => [],
            };
            if ($types !== []) {
                $query->whereIn('type', $types);
            }
        });

        $query->when($filters['from'] ?? null, function ($query, string $from): void {
            [$start] = Timezone::localDayToUtcRange($from);
            $query->where('occurred_at', '>=', $start);
        });
        $query->when($filters['to'] ?? null, function ($query, string $to): void {
            [, $end] = Timezone::localDayToUtcRange($to);
            $query->where('occurred_at', '<=', $end);
        });

        $paginator = $query->paginate(20)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (InventoryTransaction $transaction): array => $this->presentTransaction($transaction));

        return Inertia::render('inventory/Movements', [
            'movements' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $type,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'typeOptions' => [
                ['value' => 'all', 'label' => 'Semua tipe'],
                ['value' => 'receipt', 'label' => 'Penerimaan'],
                ['value' => 'issue', 'label' => 'Stok keluar'],
                ['value' => 'count', 'label' => 'Stok opname'],
                ['value' => 'sale', 'label' => 'Penjualan'],
                ['value' => 'sale_return', 'label' => 'Retur penjualan'],
                ['value' => 'opening', 'label' => 'Saldo awal'],
            ],
        ]);
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = trim((string) ($data['q'] ?? ''));
        if ($query === '') {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($query, '%_\\').'%';
        $products = Product::query()
            ->with([
                'inventoryBalances',
                'units' => fn ($units) => $units
                    ->where('is_active', true)
                    ->orderByDesc('is_base_unit')
                    ->orderBy('conversion_quantity')
                    ->orderBy('name'),
            ])
            ->where('is_active', true)
            ->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhereHas('barcodes', fn ($barcodes) => $barcodes->where('barcode', 'like', $like));
            })
            ->orderBy('name')
            ->limit(8)
            ->get()
            ->map(fn (Product $product): array => $this->presentProduct($product));

        return response()->json(['data' => $products]);
    }

    public function issue(IssueStockRequest $request): RedirectResponse
    {
        $unit = $this->activeUnit($request->integer('product_unit_id'));
        $this->inventory->issue(
            $request->user(),
            $unit->product,
            $unit,
            (float) $request->validated('quantity'),
            'stock_issue',
            $request->validated('notes'),
            quantityErrorKey: 'quantity',
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stok keluar berhasil dicatat.']);

        return to_route('inventory.index');
    }

    public function adjust(AdjustStockRequest $request): RedirectResponse
    {
        $product = Product::query()->where('is_active', true)->findOrFail($request->integer('product_id'));
        $this->inventory->adjustToCount(
            $request->user(),
            $product,
            (float) $request->validated('counted_quantity'),
            (string) $request->validated('reason'),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stok berhasil disesuaikan dengan hasil hitung fisik.']);

        return to_route('inventory.index');
    }

    private function activeUnit(int $productUnitId): ProductUnit
    {
        return ProductUnit::query()
            ->with('product')
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->findOrFail($productUnitId);
    }

    /** @return array<string, mixed> */
    private function presentBalance(InventoryBalance $balance): array
    {
        $product = $balance->product;

        return [
            'id' => $balance->id,
            'product_id' => $product->id,
            'product' => $product->name,
            'sku' => $product->sku,
            'location' => $balance->location->name,
            'quantity' => (float) $balance->quantity,
            'unit' => $product->unit,
            'average_cost' => (float) $balance->average_cost,
            'stock_value' => (float) $balance->stock_value,
            'minimum_stock' => (float) $product->minimum_stock,
            'is_low_stock' => (float) $balance->quantity <= (float) $product->minimum_stock,
            'product_option' => $this->presentProduct($product, $balance),
        ];
    }

    /** @return array<string, mixed> */
    private function presentProduct(Product $product, ?InventoryBalance $balance = null): array
    {
        $balance ??= $product->inventoryBalances->first();
        $stock = (float) ($balance?->quantity ?? 0);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'stock' => $stock,
            'cost_price' => (float) $product->cost_price,
            'average_cost' => (float) ($balance?->average_cost ?? $product->average_cost_price),
            'minimum_stock' => (float) $product->minimum_stock,
            'is_low_stock' => $stock <= (float) $product->minimum_stock,
            'units' => $product->units->map(fn (ProductUnit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'conversion_quantity' => (float) $unit->conversion_quantity,
                'is_base_unit' => $unit->is_base_unit,
                'is_default_purchase_unit' => $unit->is_default_purchase_unit,
                'is_default_sale_unit' => $unit->is_default_sale_unit,
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentTransaction(InventoryTransaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'number' => $transaction->transaction_number,
            'type' => $transaction->type,
            'type_label' => $this->typeLabel($transaction->type),
            'occurred_at' => Timezone::convertToLocalTime(
                $transaction->occurred_at,
                Timezone::getCurrentBusinessTimeoffset(),
                'd/m/Y H:i',
            ),
            'notes' => $transaction->notes,
            'user' => $transaction->user?->name,
            'balance_after' => $transaction->lines->first() !== null
                ? (float) $transaction->lines->first()->balance_quantity_after
                : null,
            'lines' => $transaction->lines->map(fn (InventoryTransactionLine $line): array => [
                'product' => $line->product->name,
                'sku' => $line->product->sku,
                'unit' => $line->productUnit?->name ?? $line->product->unit,
                'quantity' => (float) $line->quantity,
                'base_quantity' => (float) $line->base_quantity,
                'unit_cost' => (float) $line->unit_cost,
                'total_cost' => (float) $line->total_cost,
                'average_cost_after' => (float) $line->average_cost_after,
                'balance_quantity_after' => (float) $line->balance_quantity_after,
            ]),
        ];
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'stock_receipt', 'purchase_receipt' => 'Penerimaan',
            'stock_issue' => 'Stok keluar',
            'stock_count' => 'Stok opname',
            'sale' => 'Penjualan',
            'sale_return' => 'Retur penjualan',
            'opening_balance' => 'Saldo awal',
            default => $type,
        };
    }
}
