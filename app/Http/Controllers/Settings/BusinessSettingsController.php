<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBusinessSettingsRequest;
use App\Http\Requests\Settings\UpdateReceiptSettingsRequest;
use App\Models\Location;
use App\Services\Business\BusinessSettingsService;
use App\Support\LocationOpeningHours;
use App\Support\StoreTimezone;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BusinessSettingsController extends Controller
{
    public function __construct(private readonly BusinessSettingsService $businessSettings) {}

    public function edit(): Response
    {
        return $this->page('business');
    }

    public function locations(): Response
    {
        return $this->page('locations');
    }

    public function receipt(): Response
    {
        $business = $this->businessSettings->current();

        return Inertia::render('settings/Receipt', [
            'business' => $business->toSharedArray(),
        ]);
    }

    public function update(UpdateBusinessSettingsRequest $request): RedirectResponse
    {
        /** @var array{name: string, address: string|null, phone: string|null} $data */
        $data = $request->validated();
        $this->businessSettings->update($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan bisnis berhasil disimpan.']);

        return to_route('business.edit');
    }

    public function updateReceipt(UpdateReceiptSettingsRequest $request): RedirectResponse
    {
        /** @var array{receipt_footer: string|null} $data */
        $data = $request->validated();
        $this->businessSettings->update($request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan struk berhasil disimpan.']);

        return to_route('receipt.edit');
    }

    private function page(string $section): Response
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
                'city' => $location->city,
                'zip_code' => $location->zip_code,
                'country' => $location->country,
                'phone' => $location->phone,
                'email' => $location->email,
                'timezone' => $location->timezone,
                'opening_hours' => LocationOpeningHours::normalize($location->opening_hours),
                'is_active' => $location->is_active,
                'status_label' => $location->status_label,
                'address_line' => $location->address_line,
                'initial' => $location->initial,
                'users_count' => $location->users_count,
                'pos_machines_count' => $location->pos_machines_count,
            ]);

        return Inertia::render('settings/Business', [
            'business' => $this->businessSettings->current()->toSharedArray(),
            'section' => $section,
            'locations' => $locations,
            'timezones' => StoreTimezone::options(),
            'countries' => collect(config('countries', []))
                ->map(fn (array $country): array => [
                    'value' => $country['name'],
                    'label' => $country['name'],
                ])
                ->values()
                ->all(),
            'phoneCountries' => config('countries', []),
        ]);
    }
}
