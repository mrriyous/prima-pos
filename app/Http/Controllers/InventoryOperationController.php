<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Http\Resources\Paginated;
use App\Http\Resources\StockAdjustmentDetailResource;
use App\Http\Resources\StockAdjustmentListResource;
use App\Models\Location;
use App\Models\StockAdjustment;
use App\Services\Inventory\StockAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryOperationController extends Controller
{
    public function adjustments(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,draft,completed'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        $paginator = StockAdjustment::query()
            ->with(['creator', 'location'])
            ->withCount('items')
            ->search($search)
            ->withStatus($status)
            ->localDateBetween('adjusted_at', $filters['from'] ?? null, $filters['to'] ?? null)
            ->latest('adjusted_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('inventory/adjustments/Index', [
            'adjustments' => Paginated::make($paginator, StockAdjustmentListResource::class),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
        ]);
    }

    public function showAdjustment(Request $request, StockAdjustment $stockAdjustment): Response
    {
        $stockAdjustment->load(['location', 'creator', 'items.product', 'items.unit', 'inventoryTransactions']);

        return Inertia::render('inventory/adjustments/Show', [
            'adjustment' => StockAdjustmentDetailResource::make($stockAdjustment)->resolve($request),
        ]);
    }

    public function createAdjustment(Request $request): Response
    {
        $locations = $request->user()->postableLocations();

        return Inertia::render('inventory/adjustments/Form', [
            'reasonOptions' => StockAdjustment::reasonOptions(),
            'locations' => $locations->map(fn (Location $location): array => ['value' => (string) $location->id, 'label' => $location->name])->values(),
            'defaults' => [
                'adjusted_at' => Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d'),
                'location_id' => (string) ($locations->firstWhere('id', $request->user()->location_id) ?? $locations->first())?->id,
            ],
        ]);
    }

    public function storeAdjustment(StoreStockAdjustmentRequest $request, StockAdjustmentService $service): RedirectResponse
    {
        $service->create($request->user(), $request->adjustmentData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock Adjustment berhasil disimpan.']);

        return to_route('inventory.adjustments.index');
    }
}
