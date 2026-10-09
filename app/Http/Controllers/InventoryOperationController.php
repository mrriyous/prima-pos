<?php

namespace App\Http\Controllers;

use App\Models\StockAdjustment;
use App\Services\Inventory\StockAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryOperationController extends Controller
{
    public function adjustments(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = StockAdjustment::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('number', 'like', $like)
                ->orWhere('reason', 'like', $like)
                ->orWhere('notes', 'like', $like)
                ->orWhereHas('creator', fn ($user) => $user->where('name', 'like', $like))
                ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', $like)->orWhere('sku', 'like', $like))))
            ->with('creator')->withCount('items')->latest()->paginate(20)->withQueryString();

        return Inertia::render('inventory/adjustments/Index', [
            'adjustments' => $rows->through(fn (StockAdjustment $row): array => [
                'id' => $row->id, 'number' => $row->number, 'reason' => StockAdjustment::reasonLabel($row->reason),
                'notes' => $row->notes, 'item_count' => $row->items_count, 'created_by' => $row->creator?->name,
                'completed_at' => $row->completed_at_label, 'is_draft' => $row->isDraft(),
            ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function createAdjustment(): Response
    {
        return Inertia::render('inventory/adjustments/Form', ['reasonOptions' => StockAdjustment::reasonOptions()]);
    }

    public function storeAdjustment(Request $request, StockAdjustmentService $service): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(StockAdjustment::reasons())], 'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'], 'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'not_in:0'],
        ]);
        $service->create($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penyesuaian stok berhasil disimpan.']);

        return to_route('inventory.adjustments.index');
    }
}
