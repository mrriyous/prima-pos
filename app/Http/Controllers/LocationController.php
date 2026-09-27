<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLocationRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Models\Location;
use App\Models\User;
use App\Services\Business\LocationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class LocationController extends Controller
{
    public function __construct(private readonly LocationService $locations) {}

    public function index(): RedirectResponse
    {
        return to_route('business.locations');
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        /** @var array{name: string, code: string, address?: string|null, phone?: string|null, timezone: string} $data */
        $data = $request->validated();
        $this->locations->create($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lokasi berhasil ditambahkan.']);

        return to_route('business.locations');
    }

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        /** @var array{name: string, code: string, address?: string|null, phone?: string|null, timezone: string} $data */
        $data = $request->validated();
        $this->locations->update($request->user(), $location, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lokasi berhasil diperbarui.']);

        return to_route('business.locations');
    }

    public function destroy(Location $location): RedirectResponse
    {
        $actor = request()->user();
        abort_unless($actor instanceof User, 403);
        $this->locations->delete($actor, $location);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lokasi berhasil dihapus.']);

        return to_route('business.locations');
    }
}
