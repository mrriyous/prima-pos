<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Scopes\LocationScope;
use App\Models\StockOpname;
use App\Models\StockOpnameAssignment;
use App\Models\StockOpnameAssignmentItem;
use App\Models\StockOpnameItem;
use App\Models\StockOpnameLocation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly DocumentNumberService $numbers,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveDraft(User $actor, array $data, ?StockOpname $opname = null): StockOpname
    {
        return DB::transaction(function () use ($actor, $data, $opname): StockOpname {
            if ($opname !== null && $opname->status !== StockOpname::STATUS_DRAFT) {
                throw ValidationException::withMessages(['stock_opname' => 'Campaign yang sudah dipublikasikan tidak dapat diubah.']);
            }

            $before = $opname?->getAttributes();
            $notes = array_key_exists('notes', $data) ? $data['notes'] : null;
            $includeSubcategories = array_key_exists('include_subcategories', $data) ? (bool) $data['include_subcategories'] : false;
            $categoryIds = array_key_exists('category_ids', $data) ? $data['category_ids'] : [];
            $productIds = array_key_exists('product_ids', $data) ? $data['product_ids'] : [];
            $scheduledAt = array_key_exists('scheduled_at', $data) ? $data['scheduled_at'] : null;
            $values = [
                'business_id' => $actor->business_id,
                'name' => trim($data['name']),
                'notes' => filled($notes) ? trim($notes) : null,
                'status' => StockOpname::STATUS_DRAFT,
                'scope_type' => $data['scope_type'],
                'include_subcategories' => $includeSubcategories,
                'scope_data' => [
                    'location_ids' => array_values(array_unique(array_map('intval', $data['location_ids']))),
                    'category_ids' => array_values(array_unique(array_map('intval', $categoryIds))),
                    'product_ids' => array_values(array_unique(array_map('intval', $productIds))),
                ],
                'assignment_mode' => $data['assignment_mode'],
                'assignment_plan' => $data['assignment_plan'],
                'scheduled_at' => $scheduledAt,
            ];

            if ($opname === null) {
                $values['created_by'] = $actor->id;
                $values['number'] = $this->numbers->next(StockOpname::query(), 'SO');
                $opname = StockOpname::create($values);
                $action = 'created';
            } else {
                $opname->update($values);
                $action = 'updated';
            }
            $this->audit($opname, $actor, $action, $opname, $before, $opname->fresh()->getAttributes());

            return $opname->fresh();
        });
    }

    public function publish(User $actor, StockOpname $opname): StockOpname
    {
        return DB::transaction(function () use ($actor, $opname): StockOpname {
            $locked = StockOpname::query()->lockForUpdate()->findOrFail($opname->id);
            if ($locked->status !== StockOpname::STATUS_DRAFT) {
                throw ValidationException::withMessages(['stock_opname' => 'Stock Opname ini sudah dipublikasikan.']);
            }

            $scope = $locked->scope_data;
            $products = $this->scopeProducts($locked)->values();
            if ($products->isEmpty()) {
                throw ValidationException::withMessages(['scope' => 'Cakupan Stock Opname tidak memiliki produk.']);
            }

            foreach ($scope['location_ids'] as $locationId) {
                $location = Location::query()->whereKey($locationId)->where('business_id', $actor->business_id)->where('is_active', true)->firstOrFail();
                $inventoryLocation = InventoryLocation::query()->where('location_id', $location->id)->where('is_active', true)->orderByDesc('is_default')->firstOrFail();
                $run = $locked->locations()->create([
                    'location_id' => $location->id,
                    'inventory_location_id' => $inventoryLocation->id,
                    'status' => StockOpnameLocation::STATUS_READY,
                    'snapshot_at' => now(),
                ]);

                $items = collect();
                foreach ($products as $product) {
                    $balance = InventoryBalance::withoutGlobalScope(LocationScope::class)
                        ->where('product_id', $product->id)
                        ->where('inventory_location_id', $inventoryLocation->id)
                        ->lockForUpdate()
                        ->first();
                    if ($balance === null) {
                        continue;
                    }
                    $overlap = DB::table('stock_opname_items')
                        ->join('stock_opname_locations', 'stock_opname_locations.id', '=', 'stock_opname_items.stock_opname_location_id')
                        ->where('stock_opname_locations.location_id', $location->id)
                        ->where('stock_opname_items.product_id', $product->id)
                        ->whereIn('stock_opname_locations.status', [StockOpnameLocation::STATUS_READY, StockOpnameLocation::STATUS_COUNTING, StockOpnameLocation::STATUS_PENDING_REVIEW])
                        ->exists();
                    if ($overlap) {
                        throw ValidationException::withMessages(['scope' => "{$product->name} sudah berada dalam Stock Opname aktif di {$location->name}."]);
                    }
                    $baseUnit = $product->units->firstWhere('is_base_unit', true) ?: $product->units->first();
                    $items->push($run->items()->create([
                        'product_id' => $product->id,
                        'base_unit_id' => $baseUnit?->id,
                        'unit_conversions' => $product->units->mapWithKeys(fn ($unit): array => [(string) $unit->id => (float) $unit->conversion_quantity])->all(),
                        'system_qty_snapshot' => $balance->quantity,
                        'status' => StockOpnameItem::STATUS_PENDING,
                    ]));
                }
                if ($items->isEmpty()) {
                    throw ValidationException::withMessages(['scope' => "Tidak ada produk terdaftar di {$location->name} untuk cakupan ini."]);
                }
                $this->createAssignments($locked, $run, $items, $location->id, 1);
            }

            $locked->update(['status' => StockOpname::STATUS_PUBLISHED, 'published_at' => now()]);
            $this->audit($locked, $actor, 'published', $locked, null, ['locations' => $locked->locations()->count(), 'products' => $products->count()]);

            return $locked->fresh('locations.assignments.items');
        });
    }

    /** @param list<int> $itemIds */
    public function requestRecount(User $actor, StockOpnameLocation $run, array $itemIds, int $cashierId): StockOpnameLocation
    {
        return DB::transaction(function () use ($actor, $run, $itemIds, $cashierId): StockOpnameLocation {
            $locked = StockOpnameLocation::query()->lockForUpdate()->findOrFail($run->id);
            if ($locked->status !== StockOpnameLocation::STATUS_PENDING_REVIEW) {
                throw ValidationException::withMessages(['location' => 'Recount hanya dapat diminta saat menunggu review.']);
            }
            $cashier = $this->eligibleCashier($cashierId, $locked->location_id, $actor->business_id);
            $items = $locked->items()->whereKey($itemIds)->get();
            if ($items->count() !== count(array_unique($itemIds))) {
                throw ValidationException::withMessages(['items' => 'Produk recount tidak valid.']);
            }
            $round = (int) $locked->assignments()->max('round_number') + 1;
            $assignment = $locked->assignments()->create(['cashier_id' => $cashier->id, 'round_number' => $round, 'status' => StockOpnameAssignment::STATUS_ASSIGNED]);
            foreach ($items as $item) {
                $assignment->items()->create(['stock_opname_item_id' => $item->id, 'count_status' => StockOpnameAssignmentItem::STATUS_PENDING]);
                $item->update(['status' => StockOpnameItem::STATUS_PENDING]);
            }
            $locked->update(['status' => StockOpnameLocation::STATUS_COUNTING]);
            $this->audit($locked->stockOpname, $actor, 'recount_requested', $assignment, null, ['item_ids' => $items->pluck('id')->all(), 'cashier_id' => $cashier->id]);

            return $locked->fresh('assignments.items');
        });
    }

    public function reassign(User $actor, StockOpnameAssignment $assignment, int $cashierId): StockOpnameAssignment
    {
        return DB::transaction(function () use ($actor, $assignment, $cashierId): StockOpnameAssignment {
            $locked = StockOpnameAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if (! in_array($locked->status, [StockOpnameAssignment::STATUS_ASSIGNED, StockOpnameAssignment::STATUS_IN_PROGRESS], true)) {
                throw ValidationException::withMessages(['assignment' => 'Tugas yang sudah dikirim tidak dapat dialihkan.']);
            }
            $locked->loadMissing('locationRun.stockOpname');
            $cashier = $this->eligibleCashier($cashierId, $locked->locationRun->location_id, $locked->locationRun->stockOpname->business_id);
            $before = ['cashier_id' => $locked->cashier_id];
            $locked->update(['cashier_id' => $cashier->id]);
            $this->audit($locked->locationRun->stockOpname, $actor, 'assignment_reassigned', $locked, $before, ['cashier_id' => $cashier->id]);

            return $locked->fresh();
        });
    }

    public function approve(User $actor, StockOpnameLocation $run): StockOpnameLocation
    {
        return DB::transaction(function () use ($actor, $run): StockOpnameLocation {
            $locked = StockOpnameLocation::query()->lockForUpdate()->findOrFail($run->id);
            if ($locked->posted_at !== null) {
                return $locked;
            }
            if ($locked->status !== StockOpnameLocation::STATUS_PENDING_REVIEW) {
                throw ValidationException::withMessages(['location' => 'Lokasi belum siap disetujui.']);
            }
            $locked->load(['items.product', 'items.assignmentItems.assignment', 'inventoryLocation', 'stockOpname']);
            foreach ($locked->items as $item) {
                $latest = $item->assignmentItems->sortByDesc(fn ($entry) => $entry->assignment->round_number)->first();
                if ($latest === null || $latest->count_status === StockOpnameAssignmentItem::STATUS_PENDING) {
                    throw ValidationException::withMessages(['items' => 'Semua produk harus dihitung atau dikecualikan sebelum persetujuan.']);
                }
                if ($latest->count_status === StockOpnameAssignmentItem::STATUS_COUNTED) {
                    $this->inventory->adjustToOpname($actor, $item->product, $locked->inventoryLocation, (float) $latest->counted_base_qty, $locked);
                    $item->update(['status' => StockOpnameItem::STATUS_COUNTED]);
                } else {
                    $item->update(['status' => StockOpnameItem::STATUS_EXCLUDED]);
                }
            }
            $locked->update(['status' => StockOpnameLocation::STATUS_COMPLETED, 'approved_by' => $actor->id, 'approved_at' => now(), 'posted_at' => now()]);
            $this->audit($locked->stockOpname, $actor, 'approved_and_posted', $locked, null, ['posted_at' => $locked->posted_at]);
            $this->syncCampaignStatus($locked->stockOpname);

            return $locked->fresh();
        });
    }

    public function cancelLocation(User $actor, StockOpnameLocation $run): StockOpnameLocation
    {
        return DB::transaction(function () use ($actor, $run): StockOpnameLocation {
            $locked = StockOpnameLocation::query()->lockForUpdate()->findOrFail($run->id);
            if ($locked->posted_at !== null || in_array($locked->status, [StockOpnameLocation::STATUS_COMPLETED, StockOpnameLocation::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages(['location' => 'Lokasi yang sudah ditutup tidak dapat dibatalkan.']);
            }
            $locked->loadMissing('stockOpname');
            $locked->update(['status' => StockOpnameLocation::STATUS_CANCELLED, 'cancelled_at' => now()]);
            $this->audit($locked->stockOpname, $actor, 'location_cancelled', $locked);
            $this->syncCampaignStatus($locked->stockOpname);

            return $locked->fresh();
        });
    }

    public function cancel(User $actor, StockOpname $opname): StockOpname
    {
        return DB::transaction(function () use ($actor, $opname): StockOpname {
            $locked = StockOpname::query()->lockForUpdate()->findOrFail($opname->id);
            if ($locked->status === StockOpname::STATUS_COMPLETED || $locked->status === StockOpname::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['stock_opname' => 'Stock Opname ini sudah ditutup.']);
            }
            if ($locked->locations()->whereNotNull('posted_at')->exists()) {
                throw ValidationException::withMessages(['stock_opname' => 'Campaign dengan lokasi yang sudah diposting tidak dapat dibatalkan.']);
            }
            $locked->locations()->update(['status' => StockOpnameLocation::STATUS_CANCELLED, 'cancelled_at' => now()]);
            $locked->update(['status' => StockOpname::STATUS_CANCELLED, 'cancelled_at' => now()]);
            $this->audit($locked, $actor, 'cancelled', $locked);

            return $locked->fresh();
        });
    }

    private function scopeProducts(StockOpname $opname): Collection
    {
        $query = Product::query()->active()->with(['units' => fn ($units) => $units->active()->ordered()])->orderBy('id');
        $scope = $opname->scope_data;
        if ($opname->scope_type === 'products') {
            $query->whereKey($scope['product_ids']);
        } elseif ($opname->scope_type === 'categories') {
            $ids = collect($scope['category_ids']);
            if ($opname->include_subcategories) {
                $frontier = $ids;
                while ($frontier->isNotEmpty()) {
                    $children = ProductCategory::query()->whereIn('parent_id', $frontier)->pluck('id')->diff($ids);
                    $ids = $ids->merge($children)->unique();
                    $frontier = $children;
                }
            }
            $query->whereIn('product_category_id', $ids);
        }

        return $query->get();
    }

    private function createAssignments(StockOpname $opname, StockOpnameLocation $run, Collection $items, int $locationId, int $round): void
    {
        $plan = collect($opname->assignment_plan)->first(fn (array $entry): bool => (int) $entry['location_id'] === $locationId);
        if ($plan === null) {
            throw ValidationException::withMessages(['assignment_plan' => 'Pilih kasir untuk setiap lokasi.']);
        }
        $cashierIds = array_key_exists('cashier_ids', $plan) ? $plan['cashier_ids'] : [];
        $cashierIds = array_values(array_unique(array_map('intval', $cashierIds)));
        if ($cashierIds === []) {
            throw ValidationException::withMessages(['assignment_plan' => 'Pilih minimal satu kasir untuk setiap lokasi.']);
        }
        foreach ($cashierIds as $cashierId) {
            $this->eligibleCashier($cashierId, $locationId, $opname->business_id);
        }

        $buckets = array_fill_keys($cashierIds, []);
        if ($opname->assignment_mode === 'automatic') {
            foreach ($items->values() as $index => $item) {
                $buckets[$cashierIds[$index % count($cashierIds)]][] = $item;
            }
        } else {
            $byProduct = $items->keyBy('product_id');
            $seen = [];
            $manualAssignments = array_key_exists('assignments', $plan) ? $plan['assignments'] : [];
            foreach ($manualAssignments as $manual) {
                $cashierId = (int) $manual['cashier_id'];
                if (! array_key_exists($cashierId, $buckets)) {
                    throw ValidationException::withMessages(['assignment_plan' => 'Kasir manual tidak terdaftar untuk lokasi ini.']);
                }
                $manualProductIds = array_key_exists('product_ids', $manual) ? $manual['product_ids'] : [];
                foreach ($manualProductIds as $productId) {
                    $productId = (int) $productId;
                    if (isset($seen[$productId])) {
                        throw ValidationException::withMessages(['assignment_plan' => 'Satu produk tidak boleh ditugaskan ke lebih dari satu kasir.']);
                    }
                    if ($byProduct->has($productId)) {
                        $buckets[$cashierId][] = $byProduct->get($productId);
                        $seen[$productId] = true;
                    }
                }
            }
            if (count($seen) !== $items->count()) {
                throw ValidationException::withMessages(['assignment_plan' => 'Semua produk harus memiliki tepat satu kasir.']);
            }
        }

        foreach ($buckets as $cashierId => $assignedItems) {
            if ($assignedItems === []) {
                continue;
            }
            $assignment = $run->assignments()->create(['cashier_id' => $cashierId, 'round_number' => $round, 'status' => StockOpnameAssignment::STATUS_ASSIGNED]);
            foreach ($assignedItems as $item) {
                $assignment->items()->create(['stock_opname_item_id' => $item->id, 'count_status' => StockOpnameAssignmentItem::STATUS_PENDING]);
            }
        }
    }

    private function eligibleCashier(int $cashierId, int $locationId, int $businessId): User
    {
        $cashier = User::query()->whereKey($cashierId)->where('business_id', $businessId)->where('role', User::ROLE_CASHIER)->active()->firstOrFail();
        if (! $cashier->coversAllLocations() && ! $cashier->locations()->whereKey($locationId)->exists()) {
            throw ValidationException::withMessages(['cashier' => 'Kasir tidak memiliki akses ke lokasi yang dipilih.']);
        }

        return $cashier;
    }

    private function syncCampaignStatus(StockOpname $opname): void
    {
        $statuses = $opname->locations()->pluck('status');
        if ($statuses->every(fn (string $status): bool => in_array($status, [StockOpnameLocation::STATUS_COMPLETED, StockOpnameLocation::STATUS_CANCELLED], true))) {
            $opname->update(['status' => StockOpname::STATUS_COMPLETED, 'completed_at' => now()]);
        } else {
            $opname->update(['status' => StockOpname::STATUS_IN_PROGRESS]);
        }
    }

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    private function audit(StockOpname $opname, User $actor, string $action, object $entity, ?array $before = null, ?array $after = null): void
    {
        $opname->auditLogs()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'entity_type' => $entity::class,
            'entity_id' => method_exists($entity, 'getKey') ? $entity->getKey() : null,
            'before_json' => $before,
            'after_json' => $after,
            'created_at' => now(),
        ]);
    }
}
