<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePosMachineRequest;
use App\Models\CashierShift;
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

        $query = PosMachine::query()
            ->with('location:id,name')
            ->with('users:users.id,users.name')
            ->with(['shifts' => fn ($query) => $query
                ->where('status', CashierShift::STATUS_OPEN)
                ->with('cashier:id,name')])
            ->orderBy('name');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like);
            });
        });
        $query->when($filters['location_id'] ?? null, fn ($query, $locationId) => $query->where('location_id', (int) $locationId));

        $paginator = $query->paginate(15)->withQueryString();
        $rows = $paginator->getCollection()->map(function (PosMachine $machine): array {
            $openShift = $machine->shifts->first();

            return [
                'id' => $machine->id,
                'name' => $machine->name,
                'code' => $machine->code,
                'location_id' => $machine->location_id,
                'location_name' => $machine->location?->name,
                'assigned_users_only' => $machine->assigned_users_only,
                'user_ids' => $machine->assigned_users_only ? $machine->users->pluck('id')->all() : [],
                'access_summary' => $machine->access_summary,
                'has_open_shift' => $openShift !== null,
                'open_shift_operator' => $openShift?->cashier?->name,
                'has_device_token' => $machine->has_device_token,
                'device_token_label' => $machine->device_token_label,
                'device_connection_label' => $machine->device_connection_label,
                'device_validity_label' => $machine->device_validity_label,
            ];
        });

        return Inertia::render('pos-machines/Index', [
            'machines' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'location_id' => isset($filters['location_id']) ? (int) $filters['location_id'] : null,
            ],
            'active_count' => $this->machines->activeCount(),
            'max_active_pos_machines' => $this->machines->maxActiveMachines(),
            'seat_limit_message' => $this->machines->seatLimitMessage(),
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Location $location): array => [
                    'id' => $location->id,
                    'name' => $location->name,
                    'code' => $location->code,
                    'option_label' => $location->option_label,
                ]),
            'cashiers' => User::query()
                ->where('role', User::ROLE_CASHIER)
                ->orderBy('name')
                ->get()
                ->map(fn (User $cashier): array => [
                    'id' => $cashier->id,
                    'name' => $cashier->name,
                    'username' => $cashier->username,
                    'location_id' => $cashier->location_id,
                    'avatar_url' => $cashier->avatar_url,
                    'initials' => $cashier->initials,
                    'is_active' => $cashier->is_active,
                ]),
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

    public function destroy(PosMachine $posMachine): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->machines->delete($actor, $posMachine);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil dihapus.']);

        return to_route('pos-machines.index');
    }

    public function rotateDeviceToken(PosMachine $posMachine): JsonResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);

        $token = $this->deviceCredentials->rotate($actor, $posMachine);

        return response()->json([
            'message' => 'Token perangkat berhasil dibuat.',
            'token' => $token,
            'hint' => substr($token, -8),
        ]);
    }

    public function revokeDeviceToken(PosMachine $posMachine): JsonResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->deviceCredentials->revoke($actor, $posMachine);

        return response()->json(['message' => 'Akses perangkat berhasil dicabut dan Shift ditutup.']);
    }
}
