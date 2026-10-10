<?php

namespace App\Http\Controllers;

use App\Http\Resources\Paginated;
use App\Http\Resources\StockOpnameListResource;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Scopes\LocationScope;
use App\Models\StockOpname;
use App\Models\StockOpnameAssignment;
use App\Models\StockOpnameAssignmentItem;
use App\Models\StockOpnameAuditLog;
use App\Models\StockOpnameLocation;
use App\Models\User;
use App\Services\Inventory\StockOpnameService;
use App\Support\NumberFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameController extends Controller
{
    public function index(Request $request): Response
    {
        $allowed = $request->user()->accessibleLocations()->pluck('id');
        $query = StockOpname::query();
        if (! $request->user()->coversAllLocations()) {
            $query->where(function ($campaigns) use ($allowed): void {
                $campaigns->whereHas('locations', fn ($locations) => $locations->whereIn('location_id', $allowed));
                foreach ($allowed as $locationId) {
                    $campaigns->orWhereJsonContains('scope_data->location_ids', $locationId);
                }
            });
        }
        $search = trim((string) $request->query('search', ''));
        $rows = $query
            ->when($search !== '', fn ($campaigns) => $campaigns->where(fn ($inner) => $inner
                ->where('number', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")))
            ->with([
                'creator',
                'locations' => fn ($locations) => $locations->whereIn('location_id', $allowed),
                'locations.storeLocation', 'locations.items',
            ])->latest()->latest('id')->paginate(20)->withQueryString();

        $draftLocationIds = $rows->getCollection()
            ->filter(fn (StockOpname $campaign): bool => $campaign->locations->isEmpty())
            ->flatMap(fn (StockOpname $campaign): array => $campaign->scope_data['location_ids'] ?? []);
        $draftLocations = Location::query()->whereIn('id', $draftLocationIds)->whereIn('id', $allowed)->orderBy('name')->get();
        $rows->getCollection()->each(fn (StockOpname $campaign) => $campaign->setRelation(
            'listedLocations',
            $campaign->locations->isEmpty()
                ? $draftLocations->whereIn('id', $campaign->scope_data['location_ids'] ?? [])->values()
                : $campaign->locations->pluck('storeLocation')->sortBy('name')->values(),
        ));

        return Inertia::render('inventory/opnames/Index', [
            'campaigns' => Paginated::make($rows, StockOpnameListResource::class),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('inventory/opnames/Form', $this->options($request));
    }

    public function store(Request $request, StockOpnameService $service): RedirectResponse
    {
        $opname = $service->saveDraft($request->user(), $this->input($request));

        return to_route('inventory.opnames.show', $opname)->with('toast', ['type' => 'success', 'message' => 'Campaign Stock Opname disimpan.']);
    }

    public function edit(Request $request, StockOpname $stockOpname): Response
    {
        $this->assertCampaign($request, $stockOpname);
        abort_unless($stockOpname->status === StockOpname::STATUS_DRAFT, 404);

        return Inertia::render('inventory/opnames/Form', [...$this->options($request), 'campaign' => $stockOpname]);
    }

    public function update(Request $request, StockOpname $stockOpname, StockOpnameService $service): RedirectResponse
    {
        $this->assertCampaign($request, $stockOpname);
        $service->saveDraft($request->user(), $this->input($request), $stockOpname);

        return to_route('inventory.opnames.show', $stockOpname)->with('toast', ['type' => 'success', 'message' => 'Campaign Stock Opname diperbarui.']);
    }

    public function show(Request $request, StockOpname $stockOpname): Response
    {
        $this->assertCampaign($request, $stockOpname);
        $allowed = $request->user()->accessibleLocations()->pluck('id');
        $stockOpname->load([
            'creator',
            'locations' => fn ($query) => $query->whereIn('location_id', $allowed),
            'locations.storeLocation', 'locations.approver', 'locations.assignments.cashier',
            'locations.assignments.items.opnameItem.product', 'auditLogs.actor',
        ]);
        $locations = $stockOpname->locations->map(fn (StockOpnameLocation $run): array => [
            'id' => $run->id, 'location_id' => $run->location_id, 'name' => $run->storeLocation->name, 'status' => $run->status,
            'status_label' => $run->status_label,
            'snapshot_at' => $run->snapshot_at?->toIso8601String(), 'posted_at' => $run->posted_at?->toIso8601String(),
            'posted_at_label' => $run->posted_at_label,
            'assignments' => $run->assignments->map(fn (StockOpnameAssignment $assignment): array => [
                'id' => $assignment->id, 'cashier' => $assignment->cashier->name, 'round' => $assignment->round_number,
                'status' => $assignment->status, 'status_label' => $assignment->status_label,
                'can_reassign' => $assignment->canBeReassigned(), 'item_count' => $assignment->items->count(),
                'counted_count' => $assignment->items->where('count_status', '!=', StockOpnameAssignmentItem::STATUS_PENDING)->count(),
            ])->values(),
        ])->values();
        $requestedRunId = $request->integer('location_run');
        $activeRun = $stockOpname->locations->firstWhere('id', $requestedRunId);
        if ($activeRun === null) {
            $activeRun = $stockOpname->locations->first();
        }
        $reviewItems = null;
        if ($activeRun instanceof StockOpnameLocation) {
            $reviewItems = $activeRun->items()
                ->with(['product', 'assignmentItems.assignment', 'assignmentItems.counter'])
                ->orderBy('id')
                ->paginate(100, ['*'], 'review_page')
                ->withQueryString()
                ->through(function ($item) use ($activeRun): array {
                    $latest = $item->assignmentItems->sortByDesc(fn ($entry) => $entry->assignment->round_number)->first();
                    $current = InventoryBalance::withoutGlobalScope(LocationScope::class)->where('inventory_location_id', $activeRun->inventory_location_id)->where('product_id', $item->product_id)->value('quantity');
                    $counted = $latest?->counted_base_qty;
                    $intervening = round((float) $current - (float) $item->system_qty_snapshot, 4);
                    $adjustment = $counted === null ? null : round((float) $counted - (float) $current, 4);
                    $countStatus = $latest === null ? StockOpnameAssignmentItem::STATUS_PENDING : $latest->count_status;

                    return [
                        'id' => $item->id, 'product' => $item->product->name, 'sku' => $item->product->sku,
                        'snapshot' => (float) $item->system_qty_snapshot, 'expected' => (float) $current,
                        'intervening' => $intervening,
                        'count_status' => $countStatus, 'count_status_label' => StockOpnameAssignmentItem::countStatusLabel($countStatus),
                        'counted' => $counted === null ? null : (float) $counted,
                        'adjustment' => $adjustment,
                        'snapshot_label' => NumberFormat::quantity($item->system_qty_snapshot),
                        'intervening_label' => NumberFormat::quantity($intervening),
                        'expected_label' => NumberFormat::quantity($current),
                        'counted_label' => $counted === null ? null : NumberFormat::quantity($counted),
                        'adjustment_label' => $adjustment === null ? null : ($adjustment > 0 ? '+' : '').NumberFormat::quantity($adjustment),
                        'reason' => $latest?->exclusion_reason, 'counter' => $latest?->counter?->name,
                    ];
                });
        }
        $allowedRunIds = $stockOpname->locations->pluck('id');
        $allowedAssignmentIds = $stockOpname->locations->flatMap->assignments->pluck('id');
        $allowedItemIds = $stockOpname->locations->flatMap->assignments->flatMap->items->pluck('id');
        $auditLogs = $stockOpname->auditLogs;
        if (! $request->user()->coversAllLocations()) {
            $auditLogs = $auditLogs->filter(function ($log) use ($stockOpname, $allowedRunIds, $allowedAssignmentIds, $allowedItemIds): bool {
                if ($log->entity_type === StockOpname::class && (int) $log->entity_id === (int) $stockOpname->id) {
                    return true;
                }
                if ($log->entity_type === StockOpnameLocation::class) {
                    return $allowedRunIds->contains($log->entity_id);
                }
                if ($log->entity_type === StockOpnameAssignment::class) {
                    return $allowedAssignmentIds->contains($log->entity_id);
                }

                return $log->entity_type === StockOpnameAssignmentItem::class && $allowedItemIds->contains($log->entity_id);
            });
        }
        $campaignData = [
            'id' => $stockOpname->id, 'number' => $stockOpname->number, 'name' => $stockOpname->name, 'notes' => $stockOpname->notes,
            'status' => $stockOpname->status, 'status_label' => $stockOpname->status_label,
            'scheduled_at' => $stockOpname->scheduled_at?->toIso8601String(),
            'scheduled_at_label' => $stockOpname->scheduled_at_label,
            'created_at_label' => $stockOpname->created_at_label,
            'creator' => ['name' => $stockOpname->creator->name],
            'audit_logs' => $auditLogs->map(fn (StockOpnameAuditLog $log): array => [
                'id' => $log->id, 'action' => $log->action, 'action_label' => $log->action_label,
                'created_at' => $log->created_at->toIso8601String(), 'created_at_label' => $log->created_at_label,
                'actor' => ['name' => $log->actor->name],
            ])->values(),
        ];

        return Inertia::render('inventory/opnames/Show', [
            'campaign' => $campaignData, 'locationRuns' => $locations,
            'activeLocationRunId' => $activeRun?->id, 'reviewItems' => $reviewItems,
            'cashiers' => $this->cashiers($request),
        ]);
    }

    public function publish(Request $request, StockOpname $stockOpname, StockOpnameService $service): RedirectResponse
    {
        $this->assertCampaign($request, $stockOpname);
        $allowed = $request->user()->accessibleLocations()->pluck('id');
        $locationIds = array_key_exists('location_ids', $stockOpname->scope_data) ? $stockOpname->scope_data['location_ids'] : [];
        abort_unless(collect($locationIds)->every(fn ($id): bool => $allowed->contains((int) $id)), 403);
        $service->publish($request->user(), $stockOpname);

        return back()->with('toast', ['type' => 'success', 'message' => 'Stock Opname dipublikasikan ke kasir.']);
    }

    public function recount(Request $request, StockOpnameLocation $locationRun, StockOpnameService $service): RedirectResponse
    {
        $this->assertLocationRun($request, $locationRun);
        $data = $request->validate(['item_ids' => ['required', 'array', 'min:1'], 'item_ids.*' => ['integer'], 'cashier_id' => ['required', 'integer']]);
        $service->requestRecount($request->user(), $locationRun, $data['item_ids'], (int) $data['cashier_id']);

        return back()->with('toast', ['type' => 'success', 'message' => 'Tugas recount dibuat.']);
    }

    public function approve(Request $request, StockOpnameLocation $locationRun, StockOpnameService $service): RedirectResponse
    {
        $this->assertLocationRun($request, $locationRun);
        $service->approve($request->user(), $locationRun);

        return back()->with('toast', ['type' => 'success', 'message' => 'Hasil lokasi disetujui dan stok diposting.']);
    }

    public function reassign(Request $request, StockOpnameAssignment $assignment, StockOpnameService $service): RedirectResponse
    {
        $this->assertLocationRun($request, $assignment->locationRun);
        $data = $request->validate(['cashier_id' => ['required', 'integer']]);
        $service->reassign($request->user(), $assignment, (int) $data['cashier_id']);

        return back()->with('toast', ['type' => 'success', 'message' => 'Tugas dialihkan tanpa menghapus hitungan yang sudah tersimpan.']);
    }

    public function cancelLocation(Request $request, StockOpnameLocation $locationRun, StockOpnameService $service): RedirectResponse
    {
        $this->assertLocationRun($request, $locationRun);
        $service->cancelLocation($request->user(), $locationRun);

        return back()->with('toast', ['type' => 'success', 'message' => 'Proses Stock Opname lokasi dibatalkan.']);
    }

    public function cancel(Request $request, StockOpname $stockOpname, StockOpnameService $service): RedirectResponse
    {
        $this->assertCampaign($request, $stockOpname);
        $service->cancel($request->user(), $stockOpname);

        return back()->with('toast', ['type' => 'success', 'message' => 'Stock Opname dibatalkan.']);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:2000'],
            'location_ids' => ['required', 'array', 'min:1'], 'location_ids.*' => ['integer'],
            'scope_type' => ['required', Rule::in(['all', 'categories', 'products'])],
            'category_ids' => ['nullable', 'array'], 'category_ids.*' => ['integer'],
            'product_ids' => ['nullable', 'array'], 'product_ids.*' => ['integer'],
            'include_subcategories' => ['boolean'], 'assignment_mode' => ['required', Rule::in(['automatic', 'manual'])],
            'assignment_plan' => ['required', 'array', 'min:1'], 'assignment_plan.*.location_id' => ['required', 'integer'],
            'assignment_plan.*.cashier_ids' => ['required', 'array', 'min:1'], 'assignment_plan.*.cashier_ids.*' => ['integer'],
            'assignment_plan.*.assignments' => ['nullable', 'array'], 'assignment_plan.*.assignments.*.cashier_id' => ['required_with:assignment_plan.*.assignments', 'integer'],
            'assignment_plan.*.assignments.*.product_ids' => ['required_with:assignment_plan.*.assignments', 'array'],
            'scheduled_at' => ['nullable', 'date'],
        ]);
        $accessible = $request->user()->accessibleLocations()->pluck('id');
        abort_unless(collect($data['location_ids'])->every(fn ($id): bool => $accessible->contains((int) $id)), 403);

        return $data;
    }

    /** @return array<string, mixed> */
    private function options(Request $request): array
    {
        $locationIds = $request->user()->accessibleLocations()->pluck('id');

        return [
            'locations' => $request->user()->accessibleLocations()->map(fn ($location): array => ['id' => $location->id, 'name' => $location->name])->values(),
            'categories' => ProductCategory::query()->active()->ordered()->get()->map(fn ($category): array => ['id' => $category->id, 'name' => $category->option_label, 'parent_id' => $category->parent_id])->values(),
            'products' => Product::query()->active()->with(['inventoryBalances' => fn ($balances) => $balances->whereIn('location_id', $locationIds)])->orderBy('name')->get()->map(fn (Product $product): array => [
                'id' => $product->id, 'name' => $product->name, 'sku' => $product->sku,
                'product_category_id' => $product->product_category_id,
                'location_ids' => $product->inventoryBalances->pluck('location_id')->unique()->values(),
            ])->values(),
            'cashiers' => $this->cashiers($request),
        ];
    }

    private function cashiers(Request $request)
    {
        $locationIds = $request->user()->accessibleLocations()->pluck('id');

        return User::query()->where('role', User::ROLE_CASHIER)->active()->where(function ($query) use ($locationIds): void {
            $query->where('assigned_to_all_locations', true)->orWhereHas('locations', fn ($locations) => $locations->whereIn('locations.id', $locationIds));
        })->with('locations:id')->orderBy('name')->get()->map(fn (User $cashier): array => [
            'id' => $cashier->id, 'name' => $cashier->name,
            'location_ids' => $cashier->assigned_to_all_locations ? $locationIds->values() : $cashier->locations->pluck('id')->values(),
        ])->values();
    }

    private function assertCampaign(Request $request, StockOpname $opname): void
    {
        abort_unless((int) $opname->business_id === (int) $request->user()->business_id, 404);
        $allowed = $request->user()->accessibleLocations()->pluck('id');
        if ($opname->locations()->exists()) {
            abort_unless($opname->locations()->whereIn('location_id', $allowed)->exists(), 403);
        } elseif (! $request->user()->coversAllLocations()) {
            $locationIds = array_key_exists('location_ids', $opname->scope_data) ? $opname->scope_data['location_ids'] : [];
            abort_unless(collect($locationIds)->every(fn ($id): bool => $allowed->contains((int) $id)), 403);
        }
    }

    private function assertLocationRun(Request $request, StockOpnameLocation $run): void
    {
        $this->assertCampaign($request, $run->stockOpname);
        abort_unless($request->user()->accessibleLocations()->contains('id', $run->location_id), 403);
    }
}
