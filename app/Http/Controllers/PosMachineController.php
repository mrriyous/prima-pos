<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePosMachineRequest;
use App\Http\Resources\CashierOptionResource;
use App\Http\Resources\LocationOptionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\PosMachineResource;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Pos\PosDeviceCredentialService;
use App\Services\Pos\PosMachineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PosMachineController extends Controller
{
    public function __construct(
        private readonly PosMachineService $machines,
        private readonly PosDeviceCredentialService $deviceCredentials,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'location_id' => ['nullable', 'integer'],
        ]);

        $locationId = isset($filters['location_id']) ? (int) $filters['location_id'] : null;

        $paginator = PosMachine::query()
            ->with(['location:id,name', 'users:users.id,users.name', 'openShift.cashier:id,name'])
            ->search($filters['search'] ?? null)
            ->atLocation($locationId)
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('pos-machines/Index', [
            'machines' => Paginated::make($paginator, PosMachineResource::class),
            'filters' => ['search' => $filters['search'] ?? '', 'location_id' => $locationId],
            'active_count' => $this->machines->activeCount(),
            'max_active_pos_machines' => $this->machines->maxActiveMachines(),
            'seat_limit_message' => $this->machines->seatLimitMessage(),
            'locations' => LocationOptionResource::collection(
                Location::query()->active()->orderBy('name')->get()
            )->resolve($request),
            'cashiers' => CashierOptionResource::collection(
                User::query()->withRole(User::ROLE_CASHIER)->orderBy('name')->get()
            )->resolve($request),
        ]);
    }

    public function store(SavePosMachineRequest $request): RedirectResponse
    {
        $this->machines->create($request->user(), $request->machineData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil ditambahkan.']);

        return to_route('pos-machines.index');
    }

    public function update(SavePosMachineRequest $request, PosMachine $posMachine): RedirectResponse
    {
        $this->machines->update($request->user(), $posMachine, $request->machineData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil diperbarui.']);

        return to_route('pos-machines.index');
    }

    public function destroy(Request $request, PosMachine $posMachine): RedirectResponse
    {
        $this->machines->delete($request->user(), $posMachine);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil dihapus.']);

        return to_route('pos-machines.index');
    }

    public function rotateDeviceToken(Request $request, PosMachine $posMachine): JsonResponse
    {
        $token = $this->deviceCredentials->rotate($request->user(), $posMachine);

        return response()->json([
            'message' => 'Token perangkat berhasil dibuat.',
            'token' => $token,
            'hint' => $posMachine->refresh()->device_token_hint,
        ]);
    }

    public function revokeDeviceToken(Request $request, PosMachine $posMachine): JsonResponse
    {
        $this->deviceCredentials->revoke($request->user(), $posMachine);

        return response()->json(['message' => 'Akses perangkat berhasil dicabut dan Shift ditutup.']);
    }
}
