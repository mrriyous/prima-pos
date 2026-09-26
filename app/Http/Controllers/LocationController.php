<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLocationRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Models\Location;
use App\Models\User;
use App\Services\LocationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends Controller
{
    public function __construct(private readonly LocationService $locations) {}

    public function index(): Response
    {
        $locations = Location::query()
            ->withCount(['users', 'posMachines'])
            ->orderBy('name')
            ->get()
            ->map(fn (Location $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'address' => $location->address,
                'phone' => $location->phone,
                'users_count' => $location->users_count,
                'pos_machines_count' => $location->pos_machines_count,
            ]);

        return Inertia::render('locations/Index', ['locations' => $locations]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        /** @var array{name: string, code: string, address?: string|null, phone?: string|null} $data */
        $data = $request->validated();
        $this->locations->create($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lokasi berhasil ditambahkan.']);

        return to_route('locations.index');
    }

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        /** @var array{name: string, code: string, address?: string|null, phone?: string|null} $data */
        $data = $request->validated();
        $this->locations->update($request->user(), $location, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lokasi berhasil diperbarui.']);

        return to_route('locations.index');
    }

    public function destroy(Location $location): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->locations->archive($actor, $location);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lokasi berhasil diarsipkan.']);

        return to_route('locations.index');
    }
}
