<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Http\Requests\ForceCloseCashierShiftRequest;
use App\Http\Requests\ShiftReportIndexRequest;
use App\Models\CashierShift;
use App\Models\User;
use App\Services\Shifts\ShiftReportService;
use App\Services\Shifts\StoreOperationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ShiftReportController extends Controller
{
    public function __construct(
        private readonly ShiftReportService $reports,
        private readonly StoreOperationService $storeOperations,
    ) {}

    public function index(ShiftReportIndexRequest $request): Response
    {
        $offset = Timezone::getCurrentBusinessTimeoffset();
        $localDate = $request->validated('date')
            ?? Timezone::convertToLocalTime(now(), $offset, 'Y-m-d');
        $report = $this->reports->forDate($localDate, $request->validated('shift') ? (int) $request->validated('shift') : null);

        return Inertia::render('shifts/Index', [
            'z_report' => $request->user()->role === User::ROLE_ADMIN && $report['selected_shift_id'] !== null
                ? CashierShift::query()->find($report['selected_shift_id'])?->z_report
                : null,
            ...$report,
            'filters' => [
                'date' => $report['date'],
                'shift' => $report['selected_shift_id'],
            ],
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
