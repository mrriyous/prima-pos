<?php

namespace App\Http\Controllers;

use App\Http\Requests\CloseCashierShiftRequest;
use App\Http\Requests\OpenCashierShiftRequest;
use App\Http\Requests\StoreCashMovementRequest;
use App\Http\Resources\CashierShiftResource;
use App\Models\CashierShift;
use App\Models\InventoryLocation;
use App\Services\StoreOperationService;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class StoreOperationController extends Controller
{
    public function __construct(private readonly StoreOperationService $service) {}

    public function index(): Response
    {
        $user = request()->user();
        $baseQuery = CashierShift::query()
            ->with(['posMachine', 'cashier'])
            ->withCashTotals();
        if ($user && ! Access::allows($user, Access::SUPERVISE_SHIFTS)) {
            $baseQuery->where('user_id', $user->id);
        }

        $openShift = (clone $baseQuery)
            ->with(['movements' => fn ($query) => $query->with('user')->latest('occurred_at')])
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();

        $history = (clone $baseQuery)
            ->where('status', CashierShift::STATUS_CLOSED)
            ->latest('closed_at')
            ->limit(10)
            ->get();

        $machine = $this->service->currentPosMachine();
        $blocking = CashierShift::query()
            ->with('cashier')
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();

        return Inertia::render('store-operations/Index', [
            'openShift' => $openShift ? CashierShiftResource::make($openShift)->resolve() : null,
            'shiftHistory' => CashierShiftResource::collection($history)->resolve(),
            'context' => [
                'branch_name' => InventoryLocation::query()->where('is_default', true)->value('name') ?? 'Toko Utama',
                'pos_machine_name' => $machine->name,
                'pos_machine_code' => $machine->code,
                'cashier_name' => $user?->name ?? '',
                'machine_available' => $blocking === null || ($user !== null && (int) $blocking->user_id === (int) $user->id),
                'blocking_operator' => $blocking && $user && (int) $blocking->user_id !== (int) $user->id
                    ? $blocking->cashier?->name
                    : null,
            ],
        ]);
    }

    public function open(OpenCashierShiftRequest $request): JsonResponse
    {
        $shift = $this->service->openShift($request->user(), (float) $request->validated('opening_balance'));

        return response()->json(['message' => 'Shift berhasil dibuka.', 'shift' => CashierShiftResource::make($shift)]);
    }

    public function movement(StoreCashMovementRequest $request): JsonResponse
    {
        $movement = $this->service->addMovement($request->user(), [
            'type' => (string) $request->validated('type'),
            'amount' => (float) $request->validated('amount'),
            'reason' => (string) $request->validated('reason'),
        ]);

        return response()->json(['message' => 'Pergerakan kas berhasil dicatat.', 'movement_id' => $movement->id]);
    }

    public function close(CloseCashierShiftRequest $request): JsonResponse
    {
        $shift = $this->service->closeShift(
            $request->user(),
            (float) $request->validated('closing_counted_balance'),
            $request->validated('closing_notes'),
        );

        return response()->json(['message' => 'Shift berhasil ditutup.', 'shift' => CashierShiftResource::make($shift)]);
    }
}
