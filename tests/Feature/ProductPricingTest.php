<?php

namespace Tests\Feature;

use App\Http\Resources\ProductUnitResource;
use App\Models\Business;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\Catalog\ProductPriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ProductPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_location_price_overrides_standard_price_only_for_that_location(): void
    {
        [$admin, $product, $unit, $primary, $other] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id],
            'amount' => 6500, 'amount_wholesale' => 6500,
            'reason' => 'Biaya operasional lokasi',
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(6500.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($other->id)?->amount);
        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'product_unit_id' => $unit->id,
            'location_id' => $primary->id,
            'amount' => 6500, 'amount_wholesale' => 6500,
            'change_reason' => 'Biaya operasional lokasi',
            'created_by' => $admin->id,
        ]);
    }

    public function test_price_without_a_period_is_effective_immediately_without_an_end(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id],
            'amount' => 7000, 'amount_wholesale' => 7000,
        ])->assertSessionHasNoErrors();

        $price = ProductPrice::query()->where('location_id', $primary->id)->sole();
        $this->assertSame('2026-10-04 02:00:00', $price->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($price->ends_at);
        $this->assertSame(7000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
    }

    public function test_scheduled_location_price_uses_the_location_timezone(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id],
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
            'reason' => 'Harga pekan depan',
        ])->assertSessionHasNoErrors();

        $scheduled = ProductPrice::query()->where('location_id', $primary->id)->sole();
        $this->assertSame('2026-10-05 03:00:00', $scheduled->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-05 02:59:59 UTC'))?->amount);
        $this->assertSame(7000.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-05 03:00:00 UTC'))?->amount);
    }

    public function test_scheduled_standard_price_is_exposed_as_all_locations(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $unit->load(['product', 'prices.location', 'prices.creator']);
        $row = ProductUnitResource::make($unit)->resolve();
        $history = collect($row['price_history']);
        $scheduled = $history->firstWhere('amount', 7000.0);
        $current = $history->firstWhere('amount', 5000.0);

        $this->assertSame('Semua lokasi', $scheduled['scope_label']);
        $this->assertSame('scheduled', $scheduled['status']);
        $this->assertNull($current['ends_at']);
        $this->assertSame($current['id'], $row['main_price_id']);
    }

    public function test_temporary_all_location_price_never_replaces_the_main_price(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $main = $unit->mainRetailPrice();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 4500, 'amount_wholesale' => 4500,
            'ends_date' => '2026-10-05',
            'ends_time' => '23:59',
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame($main->id, $unit->mainRetailPrice()?->id);
        $this->assertNull($main->fresh()->ends_at);
        $this->assertSame(2, ProductPrice::query()->where('product_unit_id', $unit->id)->count());
        $this->assertSame(4500.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-05 17:00:00 UTC'))?->amount);

        $unit->load(['product', 'prices.location', 'prices.creator']);
        $row = ProductUnitResource::make($unit)->resolve();
        $this->assertSame($main->id, $row['main_price_id']);
        $this->assertSame('Rp 5.000', $row['price_label']);
    }

    public function test_only_editing_the_unit_changes_the_main_price(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 4500, 'amount_wholesale' => 4500,
        ])->assertSessionHasNoErrors();
        $this->assertSame(5000.0, (float) $unit->mainRetailPrice()?->amount);

        $this->actingAs($admin)->put(route('products.units.update', [$product, $unit]), [
            'name' => $unit->name,
            'abbreviation' => $unit->abbreviation,
            'price' => 5500, 'price_wholesale' => 5500,
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(5500.0, (float) $unit->mainRetailPrice()?->amount);
        $this->assertSame(4500.0, (float) $unit->standardRetailPrice()?->amount);
    }

    public function test_unit_and_price_forms_store_a_separate_grosir_amount(): void
    {
        [$admin, $product, $unit, $primary] = $this->pricingContext();

        $this->actingAs($admin)->put(route('products.units.update', [$product, $unit]), [
            'name' => $unit->name, 'abbreviation' => $unit->abbreviation, 'price' => 5500, 'price_wholesale' => 5000,
        ])->assertSessionHasNoErrors();
        $unit->unsetRelation('prices');
        $main = $unit->mainRetailPrice();
        $this->assertSame([5500.0, 5000.0], [(float) $main?->amount, (float) $main?->amount_wholesale]);

        $this->actingAs($admin)->put(route('products.units.update', [$product, $unit]), [
            'name' => $unit->name, 'abbreviation' => $unit->abbreviation, 'price' => 5500, 'price_wholesale' => 5100,
        ])->assertSessionHasNoErrors();
        $unit->unsetRelation('prices');
        $this->assertNotSame($main->id, $unit->mainRetailPrice()?->id);
        $this->assertSame(5100.0, (float) $unit->mainRetailPrice()?->amount_wholesale);

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500, 'amount_wholesale' => 6000,
        ])->assertSessionHasNoErrors();
        $this->assertSame(6000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount_wholesale);

        $unit->load(['product', 'resolvablePrices.location', 'resolvablePrices.creator']);
        $row = ProductUnitResource::make($unit)->resolve();
        $this->assertSame('Rp 5.100', $row['price_wholesale_label']);
        $this->assertSame('Rp 6.000', collect($row['price_history'])->firstWhere('location_id', $primary->id)['amount_wholesale_label']);
    }

    public function test_temporary_price_restores_the_previous_grosir_amount(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500, 'amount_wholesale' => 6000,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 5000, 'amount_wholesale' => 4500,
            'ends_date' => '2026-10-05', 'ends_time' => '23:59',
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(4500.0, (float) $unit->retailPriceForLocation($primary->id)?->amount_wholesale);
        $restored = $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-05 17:00:00 UTC'));
        $this->assertSame([6500.0, 6000.0], [(float) $restored?->amount, (float) $restored?->amount_wholesale]);
    }

    public function test_grosir_amount_is_required(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard', 'amount' => 4500,
        ])->assertSessionHasErrors(['amount_wholesale' => 'harga grosir wajib diisi.']);
        $this->actingAs($admin)->put(route('products.units.update', [$product, $unit]), [
            'name' => $unit->name, 'abbreviation' => $unit->abbreviation, 'price' => 5500,
        ])->assertSessionHasErrors('price_wholesale');
    }

    public function test_deleting_a_running_all_location_price_falls_back_to_the_main_price(): void
    {
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 4500, 'amount_wholesale' => 4500,
        ])->assertSessionHasNoErrors();
        $running = ProductPrice::query()->where('product_unit_id', $unit->id)->where('is_main_price', false)->sole();

        $this->actingAs($admin)->delete(route('products.units.prices.destroy', [$product, $unit, $running]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($running->fresh()->ends_at);
        $this->assertFalse($running->fresh()->trashed());
        $unit->unsetRelation('prices');
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
    }

    public function test_main_price_cannot_be_deleted(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();
        $main = $unit->mainRetailPrice();

        $this->actingAs($admin)->delete(route('products.units.prices.destroy', [$product, $unit, $main]))
            ->assertSessionHasErrors('price');

        $this->assertNull($main->fresh()->ends_at);
    }

    public function test_location_price_wins_over_a_running_all_location_price(): void
    {
        [$admin, $product, $unit, $primary, $other] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500, 'amount_wholesale' => 6500,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard', 'amount' => 4500, 'amount_wholesale' => 4500,
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(6500.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->assertSame(4500.0, (float) $unit->retailPriceForLocation($other->id)?->amount);
    }

    public function test_active_period_describes_each_boundary_combination(): void
    {
        [, , $unit, $primary] = $this->pricingContext();
        $price = fn (?string $startsAt, ?string $endsAt): ProductPrice => tap(new ProductPrice([
            'product_unit_id' => $unit->id,
            'location_id' => $primary->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]))->setRelation('location', $primary);

        $this->assertSame('05 Okt 2026 10:00 - 05 Okt 2026 12:00', $price('2026-10-05 03:00:00', '2026-10-05 05:00:00')->active_period);
        $this->assertSame('Sampai 05 Okt 2026 12:00', $price(null, '2026-10-05 05:00:00')->active_period);
        $this->assertSame('Mulai dari 05 Okt 2026 10:00', $price('2026-10-05 03:00:00', null)->active_period);
        $this->assertSame('Tanpa batas waktu', $price(null, null)->active_period);
    }

    public function test_scheduled_price_can_be_edited(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $scheduled = ProductPrice::query()->whereNull('location_id')->where('amount', 7000)->sole();
        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $scheduled]), [
            'scope' => 'standard',
            'location_ids' => [],
            'amount' => 7500, 'amount_wholesale' => 7500,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, ProductPrice::withTrashed()->count());
        $this->assertSame(7500.0, (float) $scheduled->fresh()->amount);
        $this->assertSame('2026-10-05 03:00:00', $scheduled->fresh()->starts_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_scheduled_price_can_be_moved_to_another_location(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $scheduled = ProductPrice::query()->whereNull('location_id')->where('amount', 7000)->sole();
        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $scheduled]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id],
            'amount' => 7500, 'amount_wholesale' => 7500,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame($primary->id, $scheduled->fresh()->location_id);
        $this->assertSame(5000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 03:00:00 UTC'))?->amount);
        $this->assertSame(7500.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-05 03:00:00 UTC'))?->amount);
    }

    public function test_running_location_price_can_be_moved_to_another_location(): void
    {
        [$admin, $product, $unit, $primary, $other] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id],
            'amount' => 6500, 'amount_wholesale' => 6500,
        ])->assertSessionHasNoErrors();
        $running = ProductPrice::query()->where('location_id', $primary->id)->where('amount', 6500)->sole();

        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $running]), [
            'scope' => 'locations',
            'location_ids' => [$other->id],
            'amount' => 6750, 'amount_wholesale' => 6750,
        ])->assertSessionHasNoErrors();

        $this->assertSame($other->id, $running->fresh()->location_id);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->assertSame(6750.0, (float) $unit->retailPriceForLocation($other->id)?->amount);
    }

    public function test_editing_a_price_accepts_only_one_named_location(): void
    {
        [$admin, $product, $unit, $primary, $other] = $this->pricingContext();
        $price = ProductPrice::query()->where('is_main_price', true)->sole();

        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $price]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id, $other->id],
            'amount' => 6500, 'amount_wholesale' => 6500,
        ])->assertSessionHasErrors('location_ids');
    }

    public function test_start_time_in_the_past_takes_effect_immediately(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-05 03:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();
        Date::setTestNow(now()->addSecond());

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '00:00',
        ])->assertSessionHasNoErrors();

        $price = ProductPrice::query()->whereNull('location_id')->where('amount', 7000)->sole();
        $this->assertTrue($price->starts_at->equalTo(now()));
        $this->assertSame(7000.0, (float) $unit->standardRetailPrice()?->amount);
    }

    public function test_price_with_only_an_end_time_is_effective_immediately_then_expires(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations',
            'location_ids' => [$primary->id],
            'amount' => 7000, 'amount_wholesale' => 7000,
            'ends_date' => '2026-10-04',
            'ends_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $price = ProductPrice::query()->where('location_id', $primary->id)->sole();
        $this->assertSame('2026-10-04 02:00:00', $price->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-04 03:00:00', $price->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(7000.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-04 02:30:00 UTC'))?->amount);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-04 03:00:00 UTC'))?->amount);
    }

    public function test_bounded_standard_price_restores_the_previous_price_after_it_ends(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
            'ends_date' => '2026-10-05',
            'ends_time' => '12:00',
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(5000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 02:59:59 UTC'))?->amount);
        $this->assertSame(7000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 03:00:00 UTC'))?->amount);
        $this->assertSame(5000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 05:00:00 UTC'))?->amount);
    }

    public function test_price_period_can_cross_a_later_scheduled_change(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 6000, 'amount_wholesale' => 6000,
            'starts_date' => '2026-10-05',
            'starts_time' => '09:00',
            'ends_date' => '2026-10-05',
            'ends_time' => '12:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame(6000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 02:30:00 UTC'))?->amount);
        $this->assertSame(7000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 03:30:00 UTC'))?->amount);
        $this->assertSame(7000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 05:30:00 UTC'))?->amount);
    }

    public function test_latest_price_wins_when_changes_share_the_same_start_time(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();
        $payload = [
            'scope' => 'standard',
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ];

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            ...$payload,
            'amount' => 6000, 'amount_wholesale' => 6000,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            ...$payload,
            'amount' => 7000, 'amount_wholesale' => 7000,
        ])->assertSessionHasNoErrors();

        $this->assertSame(7000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-05 03:00:00 UTC'))?->amount);
    }

    public function test_standard_price_accepts_an_empty_location_list(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'location_ids' => [],
            'amount' => 7000, 'amount_wholesale' => 7000,
        ])->assertSessionHasNoErrors();

        $this->assertSame(7000.0, (float) $unit->standardRetailPrice()?->amount);
    }

    public function test_price_period_defaults_missing_start_and_end_times(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'ends_date' => '2026-10-05',
        ])->assertSessionHasNoErrors();

        $price = ProductPrice::query()->whereNull('location_id')->where('amount', 7000)->sole();
        $this->assertSame('2026-10-04 17:00:00', $price->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-05 16:59:00', $price->ends_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_price_period_time_still_requires_a_matching_date(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05',
            'ends_time' => '12:00',
        ])->assertSessionHasErrors(['ends_date'])
            ->assertSessionDoesntHaveErrors(['starts_time']);
    }

    public function test_deleting_a_scheduled_override_restores_the_previous_override_period(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500, 'amount_wholesale' => 6500,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 7000, 'amount_wholesale' => 7000,
            'starts_date' => '2026-10-05', 'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $scheduled = ProductPrice::query()->where('location_id', $primary->id)->where('amount', 7000)->firstOrFail();
        $this->actingAs($admin)->delete(route('products.units.prices.destroy', [$product, $unit, $scheduled]))
            ->assertSessionHasNoErrors();

        $current = ProductPrice::query()->where('location_id', $primary->id)->where('amount', 6500)->firstOrFail();
        $this->assertNull($current->ends_at);
        $this->assertSoftDeleted('product_prices', ['id' => $scheduled->id]);
        $this->assertSame(6500.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-06 03:00:00 UTC'))?->amount);
    }

    public function test_deleting_a_running_location_price_falls_back_to_the_standard_price(): void
    {
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500, 'amount_wholesale' => 6500,
        ])->assertSessionHasNoErrors();
        $override = ProductPrice::query()->where('location_id', $primary->id)->sole();

        $this->actingAs($admin)->delete(route('products.units.prices.destroy', [$product, $unit, $override]))
            ->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
    }

    public function test_price_change_rejects_a_location_from_another_business(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();
        $foreignBusiness = Business::create(['name' => 'Bisnis Lain', 'slug' => 'bisnis-lain', 'status' => Business::STATUS_ACTIVE]);
        $foreignLocation = Location::withoutGlobalScopes()->create([
            'business_id' => $foreignBusiness->id,
            'name' => 'Toko Lain',
            'code' => 'LAIN',
            'timezone' => 'Asia/Jakarta',
            'timezone_offset' => 420,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations',
            'location_ids' => [$foreignLocation->id],
            'amount' => 6500, 'amount_wholesale' => 6500,
        ])->assertSessionHasErrors('location_ids');
    }

    public function test_legacy_price_without_start_date_remains_effective(): void
    {
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        DB::table('product_prices')
            ->where('product_unit_id', $unit->id)
            ->update(['starts_at' => null]);

        $unit->unsetRelation('prices');
        $this->assertSame(5000.0, (float) $unit->standardRetailPrice()?->amount);
        $this->assertTrue(ProductUnit::query()->sellable()->whereKey($unit->id)->exists());

        $unit->load(['prices.location', 'prices.creator']);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->actingAs($admin)->get(route('products.index'))->assertOk();
        $this->actingAs($admin)->get(route('products.edit', $product))->assertOk();
    }

    public function test_soft_deleted_active_price_is_not_resolved_as_current(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();
        $deleted = ProductPrice::query()->create([
            'product_unit_id' => $unit->id,
            'amount' => 9000, 'amount_wholesale' => 9000,
            'starts_at' => now()->subMinute(),
            'is_active' => true,
        ]);
        $deleted->delete();

        $unit->load('prices');

        $this->assertSame(5000.0, (float) $unit->standardRetailPrice()?->amount);
        $this->actingAs($admin)->get(route('products.index'))->assertOk();
    }

    public function test_product_form_excludes_ended_and_soft_deleted_prices(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-05 03:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $ended = ProductPrice::query()->create([
            'product_unit_id' => $unit->id,
            'amount' => 4000, 'amount_wholesale' => 4000,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);
        $deleted = ProductPrice::query()->create([
            'product_unit_id' => $unit->id,
            'amount' => 4500, 'amount_wholesale' => 4500,
            'starts_at' => now()->addDay(),
            'is_active' => true,
        ]);
        $deleted->delete();

        $this->actingAs($admin)->get(route('products.edit', $product))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('units.0.price_history', fn ($prices): bool => collect($prices)
                    ->pluck('id')
                    ->intersect([$ended->id, $deleted->id])
                    ->isEmpty()));
    }

    public function test_editing_a_temporary_price_replaces_it_without_reviving_the_old_amount(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();
        $period = ['scope' => 'standard', 'location_ids' => [], 'ends_date' => '2026-10-10', 'ends_time' => '20:00'];
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [...$period, 'amount' => 4000, 'amount_wholesale' => 3900])
            ->assertSessionHasNoErrors();
        $promo = ProductPrice::query()->where('amount', 4000)->sole();

        Date::setTestNow(Carbon::parse('2026-10-04 03:00:00 UTC'));
        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $promo]), [...$period, 'amount' => 4200, 'amount_wholesale' => 4100])
            ->assertSessionHasNoErrors();

        $visible = ProductPrice::query()->where('is_main_price', false)->get()
            ->filter(fn (ProductPrice $price): bool => in_array($price->status, ['current', 'scheduled'], true));
        $this->assertSame([4200.0], $visible->map(fn (ProductPrice $price): float => (float) $price->amount)->values()->all());
        $this->assertSame(5000.0, (float) $unit->standardRetailPrice(Carbon::parse('2026-10-11 00:00:00 UTC'))?->amount);
    }

    public function test_moving_a_running_price_start_into_the_future_edits_the_same_row(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-08 07:00:00 UTC'));
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), ['scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 86000, 'amount_wholesale' => 85000])
            ->assertSessionHasNoErrors();
        $price = ProductPrice::query()->where('amount', 86000)->sole();
        $count = ProductPrice::withTrashed()->count();

        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $price]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 86000, 'amount_wholesale' => 85000,
            'starts_date' => '2026-10-15', 'starts_time' => '14:18',
        ])->assertSessionHasNoErrors();

        $this->assertSame($count, ProductPrice::withTrashed()->count());
        $this->assertSame('2026-10-15 07:18:00', $price->fresh()->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($price->fresh()->ends_at);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->assertSame(86000.0, (float) $unit->retailPriceForLocation($primary->id, Carbon::parse('2026-10-15 08:00:00 UTC'))?->amount);
    }

    public function test_cashier_schedule_picks_the_same_price_as_the_resolver_at_any_moment(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-08 00:00:00 UTC'));
        [, , $unit, $primary, $other] = $this->pricingContext();
        $period = fn (float $amount, ?int $location, string $starts, ?string $ends) => $unit->prices()->create([
            'location_id' => $location, 'amount' => $amount, 'amount_wholesale' => $amount - 100,
            'starts_at' => Carbon::parse($starts, 'UTC'), 'ends_at' => $ends === null ? null : Carbon::parse($ends, 'UTC'), 'is_active' => true,
        ]);
        $period(4500, null, '2026-10-09 00:00', '2026-10-11 00:00');
        $period(6000, $primary->id, '2026-10-10 00:00', '2026-10-13 00:00');
        $period(6500, $primary->id, '2026-10-12 00:00', null);
        $period(7000, $other->id, '2026-10-08 00:00', null);
        $unit->load('resolvablePrices');
        $resolver = app(ProductPriceResolver::class);

        $schedule = $resolver->schedule($unit, $primary->id);

        $this->assertSame([6500.0, 6000.0, 4500.0, 5000.0], $schedule->map(fn (ProductPrice $price): float => (float) $price->amount)->all());
        foreach (['2026-10-08 12:00', '2026-10-09 12:00', '2026-10-10 12:00', '2026-10-11 12:00', '2026-10-12 12:00', '2026-10-14 12:00'] as $moment) {
            $at = Carbon::parse($moment, 'UTC');
            $first = $schedule->first(fn (ProductPrice $price): bool => $price->isEffectiveAt($at));
            $this->assertSame($resolver->resolve($unit, $primary->id, $at)?->id, $first?->id, "Different price at {$moment}");
        }
    }

    public function test_saving_an_unchanged_price_keeps_the_same_row(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), ['scope' => 'standard', 'amount' => 6000, 'amount_wholesale' => 5800])
            ->assertSessionHasNoErrors();
        $price = ProductPrice::query()->where('amount', 6000)->sole();
        $count = ProductPrice::withTrashed()->count();

        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $price]), [
            'scope' => 'standard', 'location_ids' => [], 'amount' => 6000, 'amount_wholesale' => 5800,
            'starts_date' => $price->starts_date, 'starts_time' => $price->starts_time,
        ])->assertSessionHasNoErrors();

        $this->assertSame($count, ProductPrice::withTrashed()->count());
        $this->assertSame('current', $price->fresh()->status);
    }

    /** @return array{User, Product, ProductUnit, Location, Location} */
    private function pricingContext(): array
    {
        $admin = User::factory()->admin()->create();
        $primary = Location::withoutGlobalScopes()->where('business_id', $admin->business_id)->firstOrFail();
        $other = Location::create([
            'business_id' => $admin->business_id,
            'name' => 'Toko Timur',
            'code' => 'TIMUR',
            'timezone' => 'Asia/Jakarta',
            'timezone_offset' => 420,
            'is_active' => true,
        ]);
        $this->actingAs($admin)->post(route('products.store'), [
            'name' => 'Kopi Susu',
            'sku' => 'KOPI-001',
            'cost_price' => 3500,
            'minimum_stock' => 5,
            'is_active' => true,
            'unit_name' => 'Pcs',
            'unit_abbreviation' => 'pcs',
            'price' => 5000, 'price_wholesale' => 5000,
            'barcode' => '8990000000005',
        ])->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $unit = $product->units()->sole();

        return [$admin, $product, $unit, $primary, $other];
    }
}
