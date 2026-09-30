<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveStaffRequest;
use App\Http\Requests\SwitchActiveLocationRequest;
use App\Http\Resources\LocationOptionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\StaffResource;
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

        $paginator = User::query()
            ->with('locations:locations.id,locations.name')
            ->withOpenShiftCount()
            ->search($filters['search'] ?? null)
            ->withRole($filters['role'] ?? null)
            ->withStatus($filters['status'] ?? null)
            ->orderByRole()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('team/Index', [
            'staff' => Paginated::make($paginator, StaffResource::class),
            'filters' => $filters,
            'roleSummaries' => Access::roleSummaries(),
            'locations' => LocationOptionResource::collection(
                Location::query()->active()->orderBy('name')->get()
            )->resolve($request),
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

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->staff->delete($request->user(), $user);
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
