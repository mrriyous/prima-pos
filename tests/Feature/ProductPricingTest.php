<?php

namespace Tests\Feature;

use App\Http\Resources\ProductUnitResource;
use App\Models\Business;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
            'amount' => 6500,
            'reason' => 'Biaya operasional lokasi',
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(6500.0, (float) $unit->retailPriceForLocation($primary->id)?->amount);
        $this->assertSame(5000.0, (float) $unit->retailPriceForLocation($other->id)?->amount);
        $this->assertDatabaseHas('product_prices', [
            'product_id' => $product->id,
            'product_unit_id' => $unit->id,
            'location_id' => $primary->id,
            'amount' => 6500,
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
            'amount' => 7000,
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
            'amount' => 7000,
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
            'amount' => 7000,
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
            'amount' => 4500,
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
            'amount' => 4500,
        ])->assertSessionHasNoErrors();
        $this->assertSame(5000.0, (float) $unit->mainRetailPrice()?->amount);

        $this->actingAs($admin)->put(route('products.units.update', [$product, $unit]), [
            'name' => $unit->name,
            'abbreviation' => $unit->abbreviation,
            'price' => 5500,
        ])->assertSessionHasNoErrors();

        $unit->unsetRelation('prices');
        $this->assertSame(5500.0, (float) $unit->mainRetailPrice()?->amount);
        $this->assertSame(4500.0, (float) $unit->standardRetailPrice()?->amount);
    }

    public function test_deleting_a_running_all_location_price_falls_back_to_the_main_price(): void
    {
        [$admin, $product, $unit, $primary] = $this->pricingContext();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 4500,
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
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard', 'amount' => 4500,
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
            'amount' => 7000,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $scheduled = ProductPrice::query()->whereNull('location_id')->where('amount', 7000)->sole();
        $this->actingAs($admin)->put(route('products.units.prices.update', [$product, $unit, $scheduled]), [
            'scope' => 'standard',
            'location_ids' => [],
            'amount' => 7500,
            'starts_date' => '2026-10-05',
            'starts_time' => '10:00',
        ])->assertSessionHasNoErrors();

        $this->assertSoftDeleted('product_prices', ['id' => $scheduled->id]);
        $replacement = ProductPrice::query()->whereNull('location_id')->where('amount', 7500)->sole();
        $this->assertSame('2026-10-05 03:00:00', $replacement->starts_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_start_time_in_the_past_takes_effect_immediately(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-05 03:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();
        Date::setTestNow(now()->addSecond());

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000,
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
            'amount' => 7000,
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
            'amount' => 7000,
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

    public function test_standard_price_accepts_an_empty_location_list(): void
    {
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'location_ids' => [],
            'amount' => 7000,
        ])->assertSessionHasNoErrors();

        $this->assertSame(7000.0, (float) $unit->standardRetailPrice()?->amount);
    }

    public function test_price_period_defaults_missing_start_and_end_times(): void
    {
        Date::setTestNow(Carbon::parse('2026-10-04 02:00:00 UTC'));
        [$admin, $product, $unit] = $this->pricingContext();

        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'standard',
            'amount' => 7000,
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
            'amount' => 7000,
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
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('products.units.prices.store', [$product, $unit]), [
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 7000,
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
            'scope' => 'locations', 'location_ids' => [$primary->id], 'amount' => 6500,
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
            'amount' => 6500,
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
            'price_type' => 'retail',
            'amount' => 9000,
            'starts_at' => now()->subMinute(),
            'is_active' => true,
        ]);
        $deleted->delete();

        $unit->load('prices');

        $this->assertSame(5000.0, (float) $unit->standardRetailPrice()?->amount);
        $this->actingAs($admin)->get(route('products.index'))->assertOk();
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
            'price' => 5000,
            'barcode' => '8990000000005',
        ])->assertSessionHasNoErrors();
        $product = Product::query()->where('sku', 'KOPI-001')->firstOrFail();
        $unit = $product->units()->sole();

        return [$admin, $product, $unit, $primary, $other];
    }
}
