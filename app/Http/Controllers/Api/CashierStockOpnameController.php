<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductUnit;
use App\Models\StockOpnameAssignment;
use App\Models\StockOpnameAssignmentItem;
use App\Models\User;
use App\Services\Inventory\CashierStockOpnameService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CashierStockOpnameController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'submitted'])], 'page' => ['nullable', 'integer', 'min:1']]);
        $locationId = app(TenantContext::class)->locationId();
        $status = array_key_exists('status', $data) ? $data['status'] : 'open';
        $rows = StockOpnameAssignment::query()
            ->where('cashier_id', $request->user()->id)
            ->whereHas('locationRun', fn (Builder $query) => $query->where('location_id', $locationId))
            ->when($status === 'open', fn (Builder $query) => $query
                ->whereIn('status', [StockOpnameAssignment::STATUS_ASSIGNED, StockOpnameAssignment::STATUS_IN_PROGRESS])
                ->whereHas('locationRun', fn (Builder $run) => $run->whereIn('status', ['ready', 'counting'])))
            ->when($status === 'submitted', fn (Builder $query) => $query->where('status', StockOpnameAssignment::STATUS_SUBMITTED))
            ->with(['locationRun.stockOpname', 'locationRun.storeLocation'])
            ->withCount(['items', 'items as counted_items_count' => fn (Builder $query) => $query->where('count_status', '!=', StockOpnameAssignmentItem::STATUS_PENDING)])
            ->latest()->paginate(20);

        return response()->json([
            'assignments' => $rows->getCollection()->map(fn (StockOpnameAssignment $assignment): array => $this->summary($assignment))->values(),
            'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function show(Request $request, StockOpnameAssignment $assignment): JsonResponse
    {
        $this->assertOwner($request->user(), $assignment);
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['counted', 'uncounted', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $scope = array_key_exists('scope', $data) ? $data['scope'] : 'counted';
        $term = array_key_exists('q', $data) ? trim((string) $data['q']) : '';
        $items = $assignment->items()
            ->when($scope === 'counted', fn (Builder $query) => $query->where('count_status', '!=', StockOpnameAssignmentItem::STATUS_PENDING))
            ->when($scope === 'uncounted', fn (Builder $query) => $query->where('count_status', StockOpnameAssignmentItem::STATUS_PENDING))
            ->when($term !== '', fn (Builder $query) => $query->whereHas('opnameItem.product', fn (Builder $product) => $product->search($term)))
            ->with(['opnameItem.product.units.barcodes', 'opnameItem.baseUnit'])
            ->orderBy('id')->paginate(50);
        $assignment->load(['locationRun.stockOpname', 'locationRun.storeLocation'])->loadCount(['items', 'items as counted_items_count' => fn (Builder $query) => $query->where('count_status', '!=', StockOpnameAssignmentItem::STATUS_PENDING)]);

        return response()->json([
            'assignment' => [...$this->summary($assignment), 'items' => $items->getCollection()->map(fn (StockOpnameAssignmentItem $entry): array => $this->item($entry))->values()],
            'pagination' => ['page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
        ]);
    }

    public function setQuantity(Request $request, StockOpnameAssignment $assignment, StockOpnameAssignmentItem $assignmentItem, CashierStockOpnameService $service): JsonResponse
    {
        $this->assertOwner($request->user(), $assignment);
        abort_unless((int) $assignmentItem->assignment_id === (int) $assignment->id, 404);
        $data = $request->validate(['product_unit_id' => ['required', 'integer'], 'quantity' => ['required', 'numeric', 'min:0'], 'version' => ['required', 'integer', 'min:1']]);
        $unit = ProductUnit::query()->findOrFail($data['product_unit_id']);
        $service->setQuantity($request->user(), $assignment, $assignmentItem, $unit, (float) $data['quantity'], (int) $data['version']);

        return $this->show($request, $assignment->fresh());
    }

    public function scan(Request $request, StockOpnameAssignment $assignment, CashierStockOpnameService $service): JsonResponse
    {
        $this->assertOwner($request->user(), $assignment);
        $data = $request->validate(['product_unit_id' => ['required', 'integer']]);
        $unit = ProductUnit::query()->findOrFail($data['product_unit_id']);
        $entry = $assignment->items()->whereHas('opnameItem', fn (Builder $query) => $query->where('product_id', $unit->product_id))->first();
        if ($entry === null) {
            return response()->json(['message' => 'Produk ini tidak termasuk dalam tugas Stock Opname Anda.'], 422);
        }
        $service->scan($request->user(), $assignment, $entry, $unit, (int) $entry->version);

        return $this->show($request, $assignment->fresh());
    }

    public function exclude(Request $request, StockOpnameAssignment $assignment, StockOpnameAssignmentItem $assignmentItem, CashierStockOpnameService $service): JsonResponse
    {
        $this->assertOwner($request->user(), $assignment);
        abort_unless((int) $assignmentItem->assignment_id === (int) $assignment->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'version' => ['required', 'integer', 'min:1']]);
        $service->exclude($request->user(), $assignment, $assignmentItem, $data['reason'], (int) $data['version']);

        return $this->show($request, $assignment->fresh());
    }

    public function submit(Request $request, StockOpnameAssignment $assignment, CashierStockOpnameService $service): JsonResponse
    {
        $this->assertOwner($request->user(), $assignment);
        $service->submit($request->user(), $assignment);

        return response()->json(['message' => 'Hasil Stock Opname dikirim untuk diperiksa.']);
    }

    private function assertOwner(User $cashier, StockOpnameAssignment $assignment): void
    {
        abort_unless((int) $assignment->cashier_id === (int) $cashier->id, 404);
        $assignment->loadMissing('locationRun');
        abort_unless((int) $assignment->locationRun->location_id === (int) app(TenantContext::class)->locationId(), 404);
    }

    /** @return array<string, mixed> */
    private function summary(StockOpnameAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'campaign_number' => $assignment->locationRun->stockOpname->number,
            'campaign_name' => $assignment->locationRun->stockOpname->name,
            'location_name' => $assignment->locationRun->storeLocation->name,
            'round_number' => $assignment->round_number,
            'status' => $assignment->status,
            'status_label' => match ($assignment->status) {
                StockOpnameAssignment::STATUS_ASSIGNED => 'Belum Dimulai',
                StockOpnameAssignment::STATUS_IN_PROGRESS => 'Sedang Dihitung',
                StockOpnameAssignment::STATUS_SUBMITTED => 'Sudah Dikirim',
                default => 'Digantikan',
            },
            'item_count' => $assignment->items_count,
            'counted_count' => $assignment->counted_items_count,
            'started_at' => $assignment->started_at?->toIso8601String(),
            'submitted_at' => $assignment->submitted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function item(StockOpnameAssignmentItem $entry): array
    {
        $product = $entry->opnameItem->product;
        $baseUnitName = $entry->opnameItem->baseUnit?->name;
        if ($baseUnitName === null) {
            $baseUnitName = $product->unit;
        }

        return [
            'id' => $entry->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'base_unit_id' => $entry->opnameItem->base_unit_id,
            'base_unit_name' => $baseUnitName,
            'count_status' => $entry->count_status,
            'counted_base_qty' => $entry->counted_base_qty === null ? null : (float) $entry->counted_base_qty,
            'exclusion_reason' => $entry->exclusion_reason,
            'version' => $entry->version,
            'units' => $product->units->map(function (ProductUnit $unit) use ($entry): array {
                $conversions = $entry->opnameItem->unit_conversions;
                $conversion = array_key_exists((string) $unit->id, $conversions) ? $conversions[(string) $unit->id] : $unit->conversion_quantity;

                return [
                    'id' => $unit->id, 'name' => $unit->name, 'conversion' => (float) $conversion,
                    'barcodes' => $unit->barcodes->where('is_active', true)->pluck('barcode')->values()->all(),
                ];
            })->values(),
        ];
    }
}
