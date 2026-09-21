<?php

namespace App\Http\Middleware;

use App\Http\Resources\ShiftHeaderResource;
use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $activeShift = null;
        $selectedPosMachine = null;
        if ($request->user()) {
            $user = $request->user();
            $machineId = $request->session()->get('pos_machine_id');
            if ($machineId !== null) {
                $machine = PosMachine::query()->whereKey($machineId)->where('is_active', true)->first();
                $selectedPosMachine = $machine ? [
                    'id' => $machine->id,
                    'name' => $machine->name,
                    'code' => $machine->code,
                ] : null;
            }
            $shiftQuery = CashierShift::query()
                ->with(['cashier', 'posMachine'])
                ->withCashTotals()
                ->where('status', CashierShift::STATUS_OPEN);
            if (! Access::allows($user, Access::SUPERVISE_SHIFTS)) {
                $shiftQuery->where('user_id', $user->id);
            }
            $shift = $shiftQuery->first();
            $activeShift = $shift ? ShiftHeaderResource::make($shift)->resolve() : null;
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'permissions' => $request->user() instanceof User
                    ? Access::forRole($request->user()->role)
                    : [],
            ],
            'activeShift' => $activeShift,
            'selectedPosMachine' => $selectedPosMachine,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
