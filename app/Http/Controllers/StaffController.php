<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStaffPasswordRequest;
use App\Http\Requests\UpdateStaffRequest;
use App\Models\CashierShift;
use App\Models\Location;
use App\Models\User;
use App\Services\StaffService;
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
            ->with('location:id,name')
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
            'role' => $user->role,
            'role_label' => Access::roleLabel($user->role),
            'location_id' => $user->location_id,
            'location_name' => $user->location?->name,
            'is_active' => $user->is_active,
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
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        /** @var array{name: string, username: string, email?: string|null, role: string, password: string} $data */
        $data = $request->validated();
        $this->staff->create($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun staf berhasil dibuat.']);

        return to_route('team.index');
    }

    public function update(UpdateStaffRequest $request, User $user): RedirectResponse
    {
        /** @var array{name: string, username: string, email?: string|null, role: string, is_active: bool} $data */
        $data = $request->validated();
        $this->staff->update($request->user(), $user, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akses staf berhasil diperbarui.']);

        return to_route('team.index');
    }

    public function updatePassword(UpdateStaffPasswordRequest $request, User $user): RedirectResponse
    {
        /** @var array{password: string} $data */
        $data = $request->validated();
        $this->staff->updatePassword($request->user(), $user, $data['password']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kata sandi staf berhasil diubah.']);

        return to_route('team.index');
    }

    public function destroy(User $user): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->staff->archive($actor, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun staf berhasil diarsipkan.']);

        return to_route('team.index');
    }
}
