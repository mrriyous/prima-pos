<?php

namespace App\Http\Controllers;

use App\Http\Requests\ForceCloseCashierShiftRequest;
use App\Http\Requests\ShiftReportIndexRequest;
use App\Http\Resources\LocationOptionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\RecentSaleResource;
use App\Http\Resources\ShiftCashMovementResource;
use App\Http\Resources\ShiftListResource;
use App\Http\Resources\ShiftReportResource;
use App\Models\CashierShift;
use App\Models\User;
use App\Services\Shifts\StoreOperationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShiftReportController extends Controller
{
    public function __construct(private readonly StoreOperationService $storeOperations) {}

    public function index(ShiftReportIndexRequest $request): Response
    {
        $filters = $request->filters();
        $paginator = CashierShift::query()
            ->withCashTotals()
            ->search($filters['search'])
            ->withStatus($filters['status'])
            ->atLocation($filters['location_id'])
            ->activeBetweenLocalDays($filters['from'], $filters['to'])
            ->orderByDesc('opened_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('shifts/Index', [
            'shifts' => Paginated::make($paginator, ShiftListResource::class),
            'filters' => $filters,
            'locations' => LocationOptionResource::collection($request->locations())->resolve($request),
        ]);
    }

    public function show(Request $request, int $shift): Response
    {
        $shift = CashierShift::query()
            ->withCashTotals()
            ->findOrFail($shift);
        $sales = $shift->sales()
            ->with(['cashier', 'payments'])
            ->notVoided()
            ->latest('completed_at')
            ->limit(50)
            ->get();
        $movements = $shift->movements()->latest('occurred_at')->get();

        return Inertia::render('shifts/Show', [
            'shift' => ShiftReportResource::make($shift)->resolve($request),
            'z_report' => $request->user()->role === User::ROLE_ADMIN ? $shift->z_report : null,
            'sales' => RecentSaleResource::collection($sales)->resolve($request),
            'movements' => ShiftCashMovementResource::collection($movements)->resolve($request),
        ]);
    }

    public function stop(ForceCloseCashierShiftRequest $request, CashierShift $shift): RedirectResponse
    {
        $this->storeOperations->forceCloseShift(
            $request->user(),
            $shift,
            (string) $request->validated('notes'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Shift dihentikan. Mesin dan kasir sudah bisa dipakai lagi.',
        ]);

        return back();
    }
}
