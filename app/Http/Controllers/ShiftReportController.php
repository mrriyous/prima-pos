<?php

namespace App\Http\Controllers;

use App\Http\Requests\ForceCloseCashierShiftRequest;
use App\Http\Requests\ShiftReportIndexRequest;
use App\Http\Resources\RecentSaleResource;
use App\Http\Resources\ShiftReportResource;
use App\Models\CashierShift;
use App\Models\User;
use App\Services\Shifts\StoreOperationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ShiftReportController extends Controller
{
    public function __construct(private readonly StoreOperationService $storeOperations) {}

    public function index(ShiftReportIndexRequest $request): Response
    {
        $date = $request->localDate();
        $shifts = CashierShift::query()
            ->with(['cashier', 'posMachine'])
            ->withCashTotals()
            ->activeOnLocalDay($date)
            ->orderByDesc('opened_at')
            ->get();
        $selected = $shifts->firstWhere('id', $request->shiftId()) ?? $shifts->first();
        $sales = $selected?->sales()
            ->with(['cashier', 'payments'])
            ->notVoided()
            ->latest('completed_at')
            ->limit(50)
            ->get() ?? collect();

        return Inertia::render('shifts/Index', [
            'z_report' => $request->user()->role === User::ROLE_ADMIN ? $selected?->z_report : null,
            'date' => $date,
            'shifts' => ShiftReportResource::collection($shifts)->resolve($request),
            'selected_shift_id' => $selected?->id,
            'sales' => RecentSaleResource::collection($sales)->resolve($request),
            'filters' => ['date' => $date, 'shift' => $selected?->id],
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
