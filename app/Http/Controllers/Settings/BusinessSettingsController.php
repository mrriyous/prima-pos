<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBusinessSettingsRequest;
use App\Http\Requests\Settings\UpdateReceiptSettingsRequest;
use App\Http\Resources\BusinessLocationResource;
use App\Models\Location;
use App\Services\Business\BusinessSettingsService;
use App\Services\Business\ReceiptTemplateService;
use App\Support\Countries;
use App\Support\StoreTimezone;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BusinessSettingsController extends Controller
{
    public function __construct(
        private readonly BusinessSettingsService $businessSettings,
        private readonly ReceiptTemplateService $receiptTemplates,
    ) {}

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
        $location = app(TenantContext::class)->location();

        return Inertia::render('settings/Receipt', [
            'template' => $this->receiptTemplates->template(),
            'defaultTemplate' => ReceiptTemplateService::defaultTemplate(),
            'variables' => $this->receiptTemplates->variableOptions($location),
            'previewLocation' => $location?->name,
            'limits' => [
                'lines' => ReceiptTemplateService::MAX_LINES,
                'lineLength' => ReceiptTemplateService::MAX_LINE_LENGTH,
            ],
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
        $this->receiptTemplates->update($request->user(), $request->template());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan struk berhasil disimpan.']);

        return to_route('receipt.edit');
    }

    private function page(string $section): Response
    {
        return Inertia::render('settings/Business', [
            'business' => $this->businessSettings->current()->toSharedArray(),
            'section' => $section,
            'locations' => BusinessLocationResource::collection(
                Location::query()->withCount(['users', 'posMachines'])->orderBy('name')->get()
            )->resolve(),
            'timezones' => StoreTimezone::options(),
            'countries' => Countries::options(),
            'phoneCountries' => config('countries', []),
        ]);
    }
}
