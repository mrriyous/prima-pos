<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStaffRequest;
use App\Http\Requests\SwitchActiveLocationRequest;
use App\Models\CashierShift;
use App\Models\Location;
use App\Models\User;
use App\Services\Staff\StaffService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function __construct(private readonly StaffService $staff) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:cashier,manager,admin'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $query = User::query()
            ->with('locations:locations.id,locations.name')
            ->withCount(['cashierShifts as open_shifts_count' => fn ($query) => $query->where('status', CashierShift::STATUS_OPEN)])
            ->orderByRaw("case role when 'admin' then 1 when 'manager' then 2 else 3 end")
            ->orderBy('name');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('username', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        });
        $query->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role));
        $query->when(
            ($filters['status'] ?? null) === 'active',
            fn ($query) => $query->where('is_active', true),
        );
        $query->when(
            ($filters['status'] ?? null) === 'inactive',
            fn ($query) => $query->where('is_active', false),
        );

        $paginator = $query->paginate(15)->withQueryString();
        $viewer = $request->user();
        $rows = $paginator->getCollection()->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d'),
            'gender' => $user->gender,
            'address' => $user->address,
            'city' => $user->city,
            'post_code' => $user->post_code,
            'avatar_url' => $user->avatar_url,
            'initials' => $user->initials,
            'role' => $user->role,
            'role_label' => $user->role_label,
            'assigned_to_all_locations' => $user->coversAllLocations(),
            'location_ids' => $user->coversAllLocations() ? [] : $user->locations->pluck('id')->all(),
            'location_names' => $user->coversAllLocations() ? [] : $user->locations->pluck('name')->all(),
            'is_active' => $user->is_active,
            'status_label' => $user->status_label,
            'has_open_shift' => $user->open_shifts_count > 0,
            'joined_at' => $user->formatLocalTime('created_at', 'd M Y'),
            'is_current_user' => $viewer instanceof User && $user->is($viewer),
        ]);

        return Inertia::render('team/Index', [
            'staff' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => $filters,
            'roleSummaries' => Access::roleSummaries(),
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Location $location): array => [
                    'id' => $location->id,
                    'name' => $location->name,
                    'code' => $location->code,
                    'address_line' => $location->address_line,
                ]),
            'phoneCountries' => config('countries'),
        ]);
    }

    public function store(SaveStaffRequest $request): RedirectResponse
    {
        $this->staff->create($request->user(), $request->staffData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun staf berhasil dibuat.']);

        return to_route('team.index');
    }

    public function update(SaveStaffRequest $request, User $user): RedirectResponse
    {
        $this->staff->update($request->user(), $user, $request->staffData());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data staf berhasil diperbarui.']);

        return to_route('team.index');
    }

    public function destroy(User $user): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->staff->delete($actor, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun staf berhasil dihapus.']);

        return to_route('team.index');
    }

    public function switchLocation(SwitchActiveLocationRequest $request): RedirectResponse
    {
        $location = $this->staff->switchActiveLocation($request->user(), $request->integer('location_id'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Lokasi aktif: {$location->name}."]);

        return back();
    }
}
