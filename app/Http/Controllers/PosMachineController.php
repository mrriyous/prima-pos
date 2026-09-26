<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePosMachineRequest;
use App\Http\Requests\UpdatePosMachineRequest;
use App\Models\CashierShift;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\PosDeviceCredentialService;
use App\Services\PosMachineService;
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
        ]);

        $query = PosMachine::query()
            ->with('location:id,name')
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

        $paginator = $query->paginate(15)->withQueryString();
        $rows = $paginator->getCollection()->map(function (PosMachine $machine): array {
            $openShift = $machine->shifts->first();

            return [
                'id' => $machine->id,
                'name' => $machine->name,
                'code' => $machine->code,
                'location_id' => $machine->location_id,
                'location_name' => $machine->location?->name,
                'has_open_shift' => $openShift !== null,
                'open_shift_operator' => $openShift?->cashier?->name,
                'has_device_token' => filled($machine->device_token_hash),
                'device_token_hint' => $machine->device_token_hint,
                'device_token_rotated_at' => $machine->formatLocalTime('device_token_rotated_at', 'd M Y, H:i'),
                'device_token_expires_at' => $machine->formatLocalTime('device_token_expires_at', 'd M Y, H:i'),
                'is_device_assigned' => filled($machine->device_installation_hash),
                'device_last_used_at' => $machine->formatLocalTime('device_last_used_at', 'd M Y, H:i'),
                'created_at' => $machine->formatLocalTime('created_at', 'd M Y'),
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
            ],
            'active_count' => $this->machines->activeCount(),
            'max_active_pos_machines' => $this->machines->maxActiveMachines(),
            'seat_limit_message' => $this->machines->seatLimitMessage(),
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(StorePosMachineRequest $request): RedirectResponse
    {
        /** @var array{name: string, code: string} $data */
        $data = $request->validated();
        $this->machines->create($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil ditambahkan.']);

        return to_route('pos-machines.index');
    }

    public function update(UpdatePosMachineRequest $request, PosMachine $posMachine): RedirectResponse
    {
        /** @var array{name: string, code: string} $data */
        $data = $request->validated();
        $this->machines->update($request->user(), $posMachine, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil diperbarui.']);

        return to_route('pos-machines.index');
    }

    public function destroy(PosMachine $posMachine): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->machines->archive($actor, $posMachine);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mesin POS berhasil diarsipkan.']);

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
