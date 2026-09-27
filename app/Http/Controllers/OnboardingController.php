<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOnboardingRequest;
use App\Models\User;
use App\Services\Business\StoreSetupService;
use App\Support\StoreTimezone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user instanceof User && $user->business_id !== null) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('onboarding/Index', [
            'timezones' => StoreTimezone::options(),
            'countries' => collect(config('countries', []))
                ->map(fn (array $country): array => [
                    'value' => $country['name'],
                    'label' => $country['name'],
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(StoreOnboardingRequest $request, StoreSetupService $setup): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        if ($user->business_id !== null) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validated();

        $setup->provision($user, [
            'business_name' => $validated['business_name'],
            'location_name' => $validated['location_name'],
            'location_code' => $validated['location_code'],
            'address' => $validated['address'],
            'city' => $validated['city'],
            'zip_code' => $validated['zip_code'],
            'country' => $validated['country'],
            'phone' => $user->phone,
            'timezone' => $validated['timezone'],
        ]);

        return redirect()->route('dashboard');
    }
}
