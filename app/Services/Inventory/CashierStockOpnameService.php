<?php

namespace App\Services\Inventory;

use App\Models\ProductUnit;
use App\Models\StockOpname;
use App\Models\StockOpnameAssignment;
use App\Models\StockOpnameAssignmentItem;
use App\Models\StockOpnameLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierStockOpnameService
{
    public function setQuantity(User $cashier, StockOpnameAssignment $assignment, StockOpnameAssignmentItem $entry, ProductUnit $unit, float $quantity, int $version): StockOpnameAssignment
    {
        if ($quantity < 0) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah fisik tidak boleh negatif.']);
        }

        return $this->mutate($cashier, $assignment, $entry, $version, function (StockOpnameAssignmentItem $locked) use ($cashier, $unit, $quantity): void {
            $this->assertUnit($locked, $unit);
            $locked->update([
                'count_status' => StockOpnameAssignmentItem::STATUS_COUNTED,
                'counted_base_qty' => round($quantity * $this->conversion($locked, $unit), 4),
                'counted_by' => $cashier->id,
                'counted_at' => now(),
                'exclusion_reason' => null,
                'version' => $locked->version + 1,
            ]);
        }, 'count_set');
    }

    public function scan(User $cashier, StockOpnameAssignment $assignment, StockOpnameAssignmentItem $entry, ProductUnit $unit, int $version): StockOpnameAssignment
    {
        return $this->mutate($cashier, $assignment, $entry, $version, function (StockOpnameAssignmentItem $locked) use ($cashier, $unit): void {
            $this->assertUnit($locked, $unit);
            $current = $locked->counted_base_qty === null ? 0 : (float) $locked->counted_base_qty;
            $locked->update([
                'count_status' => StockOpnameAssignmentItem::STATUS_COUNTED,
                'counted_base_qty' => round($current + $this->conversion($locked, $unit), 4),
                'counted_by' => $cashier->id,
                'counted_at' => now(),
                'exclusion_reason' => null,
                'version' => $locked->version + 1,
            ]);
        }, 'barcode_scanned');
    }

    public function exclude(User $cashier, StockOpnameAssignment $assignment, StockOpnameAssignmentItem $entry, string $reason, int $version): StockOpnameAssignment
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return $this->mutate($cashier, $assignment, $entry, $version, function (StockOpnameAssignmentItem $locked) use ($cashier, $reason): void {
            $locked->update([
                'count_status' => StockOpnameAssignmentItem::STATUS_EXCLUDED,
                'counted_base_qty' => null,
                'counted_by' => $cashier->id,
                'counted_at' => now(),
                'exclusion_reason' => trim($reason),
                'version' => $locked->version + 1,
            ]);
        }, 'item_excluded');
    }

    public function submit(User $cashier, StockOpnameAssignment $assignment): StockOpnameAssignment
    {
        return DB::transaction(function () use ($cashier, $assignment): StockOpnameAssignment {
            $locked = StockOpnameAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->assertOwnerAndOpen($cashier, $locked);
            if ($locked->items()->where('count_status', StockOpnameAssignmentItem::STATUS_PENDING)->exists()) {
                throw ValidationException::withMessages(['items' => 'Semua produk harus dihitung atau diberi alasan tidak dapat dihitung.']);
            }
            $locked->update(['status' => StockOpnameAssignment::STATUS_SUBMITTED, 'submitted_at' => now()]);
            $run = StockOpnameLocation::query()->lockForUpdate()->findOrFail($locked->stock_opname_location_id);
            if (! $run->assignments()->whereIn('status', [StockOpnameAssignment::STATUS_ASSIGNED, StockOpnameAssignment::STATUS_IN_PROGRESS])->exists()) {
                $run->update(['status' => StockOpnameLocation::STATUS_PENDING_REVIEW]);
            }
            $this->audit($locked, $cashier, 'assignment_submitted');

            return $locked->fresh();
        });
    }

    /** @param callable(StockOpnameAssignmentItem): void $change */
    private function mutate(User $cashier, StockOpnameAssignment $assignment, StockOpnameAssignmentItem $entry, int $version, callable $change, string $action): StockOpnameAssignment
    {
        return DB::transaction(function () use ($cashier, $assignment, $entry, $version, $change, $action): StockOpnameAssignment {
            $lockedAssignment = StockOpnameAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->assertOwnerAndOpen($cashier, $lockedAssignment);
            $locked = StockOpnameAssignmentItem::query()->where('assignment_id', $lockedAssignment->id)->lockForUpdate()->findOrFail($entry->id);
            if ((int) $locked->version !== $version) {
                abort(409, 'Hitungan berubah di perangkat lain. Muat ulang sebelum melanjutkan.');
            }
            $change($locked);
            $locked->opnameItem()->update(['status' => $locked->count_status]);
            if ($lockedAssignment->status === StockOpnameAssignment::STATUS_ASSIGNED) {
                $lockedAssignment->update(['status' => StockOpnameAssignment::STATUS_IN_PROGRESS, 'started_at' => now()]);
                $run = $lockedAssignment->locationRun;
                $run->update(['status' => StockOpnameLocation::STATUS_COUNTING]);
                $run->stockOpname()->whereIn('status', [StockOpname::STATUS_PUBLISHED])->update(['status' => StockOpname::STATUS_IN_PROGRESS]);
            }
            $this->audit($lockedAssignment, $cashier, $action, $locked);

            return $lockedAssignment->fresh();
        });
    }

    private function assertOwnerAndOpen(User $cashier, StockOpnameAssignment $assignment): void
    {
        abort_unless((int) $assignment->cashier_id === (int) $cashier->id, 404);
        $assignment->loadMissing('locationRun');
        if (! in_array($assignment->locationRun->status, [StockOpnameLocation::STATUS_READY, StockOpnameLocation::STATUS_COUNTING], true)) {
            throw ValidationException::withMessages(['assignment' => 'Proses Stock Opname lokasi ini sudah ditutup.']);
        }
        if (! in_array($assignment->status, [StockOpnameAssignment::STATUS_ASSIGNED, StockOpnameAssignment::STATUS_IN_PROGRESS], true)) {
            throw ValidationException::withMessages(['assignment' => 'Tugas ini sudah dikirim dan tidak dapat diubah.']);
        }
    }

    private function assertUnit(StockOpnameAssignmentItem $entry, ProductUnit $unit): void
    {
        $entry->loadMissing('opnameItem');
        if ((int) $unit->product_id !== (int) $entry->opnameItem->product_id) {
            throw ValidationException::withMessages(['product_unit_id' => 'Barcode bukan bagian dari produk yang ditugaskan.']);
        }
    }

    private function conversion(StockOpnameAssignmentItem $entry, ProductUnit $unit): float
    {
        $entry->loadMissing('opnameItem');
        $conversions = $entry->opnameItem->unit_conversions;
        $value = array_key_exists((string) $unit->id, $conversions) ? $conversions[(string) $unit->id] : null;
        if (! is_numeric($value)) {
            throw ValidationException::withMessages(['product_unit_id' => 'Satuan ini tidak termasuk snapshot Stock Opname.']);
        }

        return (float) $value;
    }

    private function audit(StockOpnameAssignment $assignment, User $actor, string $action, ?StockOpnameAssignmentItem $entry = null): void
    {
        $assignment->loadMissing('locationRun.stockOpname');
        $assignment->locationRun->stockOpname->auditLogs()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'entity_type' => $entry === null ? $assignment::class : $entry::class,
            'entity_id' => $entry === null ? $assignment->id : $entry->id,
            'after_json' => $entry === null ? ['status' => $assignment->status] : ['count_status' => $entry->count_status, 'counted_base_qty' => $entry->counted_base_qty, 'version' => $entry->version],
            'created_at' => now(),
        ]);
    }
}
