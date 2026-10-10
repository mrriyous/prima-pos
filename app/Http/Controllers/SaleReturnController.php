<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReturnSaleRequest;
use App\Http\Requests\VoidSaleRequest;
use App\Http\Resources\LocationOptionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\SaleReturnDetailResource;
use App\Http\Resources\SaleReturnListResource;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\Sales\SaleReturnService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SaleReturnController extends Controller
{
    public function __construct(private readonly SaleReturnService $returns) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'refund_method' => ['nullable', 'in:cash,bank_transfer'],
            'type' => ['nullable', 'in:return,void'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $locations = $request->user()->accessibleLocations();
        $locationId = isset($filters['location_id']) ? (int) $filters['location_id'] : null;
        if ($locationId !== null && ! $locations->contains('id', $locationId)) {
            $locationId = null;
        }
        $filters['location_id'] = $locationId;
        $search = trim((string) ($filters['search'] ?? ''));

        $paginator = SaleReturn::query()
            ->with(['sale', 'items', 'payments'])
            ->whereIn('location_id', $locations->modelKeys())
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner
                    ->where('receipt_number', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhere('cashier_name', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhere('original_invoice_number', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhereHas('items', fn (Builder $items) => $items->where('product_name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ))
            ->when(filled($filters['from'] ?? null), fn (Builder $query) => $query->whereDate('local_date', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $query) => $query->whereDate('local_date', '<=', $filters['to']))
            ->when(filled($filters['refund_method'] ?? null), fn (Builder $query) => $query->where('refund_method', $filters['refund_method']))
            ->when(filled($filters['type'] ?? null), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($locationId !== null, fn (Builder $query) => $query->where('location_id', $locationId))
            ->latest('processed_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('returns/Index', [
            'returns' => Paginated::make($paginator, SaleReturnListResource::class),
            'filters' => $filters,
            'locations' => LocationOptionResource::collection($locations)->resolve($request),
        ]);
    }

    public function show(Request $request, SaleReturn $saleReturn): Response
    {
        abort_unless($request->user()->accessibleLocations()->contains('id', $saleReturn->location_id), 404);
        $saleReturn->load(['sale', 'items', 'payments', 'shift']);

        return Inertia::render('returns/Show', [
            'refund' => SaleReturnDetailResource::make($saleReturn)->resolve($request),
        ]);
    }

    public function store(ReturnSaleRequest $request, Sale $sale): RedirectResponse
    {
        /** @var array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string, reason: string, notes?: string|null}> $items */
        $items = $request->validated('items');
        $this->returns->refund(
            $request->user(),
            $sale,
            $items,
            (string) ($request->validated('notes') ?? ''),
            approver: $request->user(),
            approvalMethod: SaleReturn::APPROVAL_MANAGER_ACCOUNT,
        );

        return to_route('sales.show', $sale)->with('success', 'Pengembalian berhasil diproses sesuai kondisi barang.');
    }

    public function void(VoidSaleRequest $request, Sale $sale): RedirectResponse
    {
        $this->returns->void($request->user(), $sale, (string) $request->validated('reason'));

        return to_route('sales.show', $sale)->with('success', 'Transaksi berhasil dibatalkan dan stok telah dikembalikan.');
    }
}
