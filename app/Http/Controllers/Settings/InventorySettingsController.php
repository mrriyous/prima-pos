<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateInventorySettingsRequest;
use App\Http\Resources\InventoryCostingPolicyResource;
use App\Models\InventoryCostingPolicy;
use App\Services\Inventory\InventoryCostingPolicyService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class InventorySettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/Inventory', [
            'method' => InventoryCostingPolicy::query()->current()->value('method') ?? 'mav',
            'history' => InventoryCostingPolicyResource::collection(InventoryCostingPolicy::query()->recent()->get())->resolve(),
        ]);
    }

    public function update(UpdateInventorySettingsRequest $request, InventoryCostingPolicyService $policies): RedirectResponse
    {
        $policies->change($request->user(), $request->validated('method'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Metode HPP berhasil diperbarui.']);

        return to_route('inventory-settings.edit');
    }
}
