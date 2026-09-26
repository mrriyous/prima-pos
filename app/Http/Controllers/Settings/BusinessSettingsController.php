<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBusinessSettingsRequest;
use App\Http\Requests\Settings\UpdateReceiptSettingsRequest;
use App\Services\BusinessSettingsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BusinessSettingsController extends Controller
{
    public function __construct(private readonly BusinessSettingsService $businessSettings) {}

    public function edit(): Response
    {
        $business = $this->businessSettings->current();

        return Inertia::render('settings/Business', [
            'business' => $business->toSharedArray(),
        ]);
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
        /** @var array{name: string, address: string|null, phone: string|null, location_code: string} $data */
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
}
