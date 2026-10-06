<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductPriceRequest;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Services\Catalog\ProductPricingService;
use App\Services\TimezoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductPriceController extends Controller
{
    public function __construct(
        private readonly ProductPricingService $pricing,
        private readonly TimezoneService $timezones,
    ) {}

    public function store(SaveProductPriceRequest $request, Product $product, ProductUnit $unit): RedirectResponse
    {
        $data = $request->priceData();
        $locationIds = $data['scope'] === 'standard' ? [null] : $data['location_ids'];
        $scheduled = $data['starts_date'] !== null;
        DB::transaction(function () use ($request, $unit, $data, $locationIds, &$scheduled): void {
            foreach ($locationIds as $locationId) {
                [$startsAt, $endsAt, $locationScheduled] = $this->period($data, $locationId);
                $scheduled = $scheduled && $locationScheduled;
                $this->pricing->change($unit, $data['amount'], $locationId, $startsAt, $endsAt, $data['reason'], $request->user());
            }
        });

        $message = $scheduled
            ? 'Perubahan harga dijadwalkan.'
            : 'Harga berhasil diubah.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('products.edit', [$product, 'tab' => 'units']);
    }

    public function update(SaveProductPriceRequest $request, Product $product, ProductUnit $unit, ProductPrice $price): RedirectResponse
    {
        abort_unless($price->product_unit_id === $unit->id, 404);
        $data = $request->priceData();
        $locationId = $price->location_id;
        [$startsAt, $endsAt, $scheduled] = $this->period($data, $locationId);

        $this->pricing->replace(
            $unit,
            $price,
            $data['amount'],
            $startsAt,
            $endsAt,
            $data['reason'],
            $request->user(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $scheduled ? 'Perubahan harga dijadwalkan.' : 'Harga berhasil diubah.',
        ]);

        return to_route('products.edit', [$product, 'tab' => 'units']);
    }

    public function destroy(Product $product, ProductUnit $unit, ProductPrice $price): RedirectResponse
    {
        abort_unless($price->product_unit_id === $unit->id, 404);
        $this->pricing->delete($price, request()->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Harga dihapus.']);

        return to_route('products.edit', [$product, 'tab' => 'units']);
    }

    /**
     * @param  array{starts_date: string|null, starts_time: string|null, ends_date: string|null, ends_time: string|null}  $data
     * @return array{Carbon, Carbon|null, bool}
     */
    private function period(array $data, ?int $locationId): array
    {
        $offset = $this->timezones->getLocationTimeoffset($locationId);
        $requestedStartsAt = $data['starts_date'] === null
            ? null
            : Carbon::createFromFormat('Y-m-d H:i', $data['starts_date'].' '.$data['starts_time'], 'UTC')->subMinutes($offset);
        $scheduled = $requestedStartsAt?->isFuture() === true;
        $startsAt = $scheduled ? $requestedStartsAt : now();
        $endsAt = $data['ends_date'] === null
            ? null
            : Carbon::createFromFormat('Y-m-d H:i', $data['ends_date'].' '.$data['ends_time'], 'UTC')->subMinutes($offset);

        if ($endsAt !== null && ! $endsAt->isFuture()) {
            throw ValidationException::withMessages(['ends_time' => 'Waktu berakhir harus berada di masa depan.']);
        }
        if ($endsAt !== null && ! $endsAt->gt($startsAt)) {
            throw ValidationException::withMessages(['ends_time' => 'Waktu berakhir harus setelah waktu mulai.']);
        }

        return [$startsAt, $endsAt, $scheduled];
    }
}
