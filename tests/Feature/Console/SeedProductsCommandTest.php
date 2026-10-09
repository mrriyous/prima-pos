<?php

namespace Tests\Feature\Console;

use App\Models\Business;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductCategory;
use App\Models\ProductPrice;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\User;
use App\Services\Catalog\ProductPriceResolver;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedProductsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_latest_product_structure_for_the_requested_business(): void
    {
        $otherBusiness = Business::query()->firstOrFail();
        [$business, $location, $inventoryLocation] = $this->tenant('Toko Tujuan');

        $this->artisan('products:seed', ['business_id' => $business->id])
            ->expectsOutputToContain('berhasil dibuat')
            ->assertSuccessful();

        $product = Product::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('sku', 'MKN-001')
            ->firstOrFail();
        $units = $product->units()->with(['barcodes', 'prices'])->get();
        $piece = $units->firstWhere('is_base_unit', true);
        $pack = $units->firstWhere('abbreviation', 'PACK');
        $carton = $units->firstWhere('abbreviation', 'DUS');
        $singleUnitProduct = Product::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('sku', 'BMD-005')
            ->firstOrFail();
        $singleUnit = $singleUnitProduct->units()->with('prices')->firstOrFail();
        $resolver = app(ProductPriceResolver::class);

        $this->assertSame(150, Product::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(0, Product::withoutGlobalScopes()->where('business_id', $otherBusiness->id)->count());
        $this->assertSame(7, ProductCategory::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertCount(3, $units);
        $this->assertNotNull($piece);
        $this->assertSame('Piece', $piece->name);
        $this->assertSame('PC', $piece->abbreviation);
        $this->assertTrue($piece->is_default_sale_unit);
        $this->assertFalse($piece->is_default_purchase_unit);
        $this->assertSame('8996001301055', $piece->barcodes->sole()->barcode);
        $this->assertSame(3500.0, (float) $piece->mainRetailPrice()->amount);
        $promo = $piece->prices->firstWhere('change_reason', 'Promo mingguan');
        $scheduled = $piece->prices->firstWhere('change_reason', 'Penyesuaian harga');
        $this->assertNotNull($promo);
        $this->assertFalse($promo->is_main_price);
        $this->assertNull($promo->location_id);
        $this->assertSame(3000.0, (float) $promo->amount);
        $this->assertTrue($promo->ends_at?->isFuture());
        $this->assertNotNull($scheduled);
        $this->assertTrue($scheduled->is_main_price);
        $this->assertSame(3700.0, (float) $scheduled->amount);
        $this->assertTrue($scheduled->starts_at?->isFuture());
        $this->assertSame(3000.0, (float) $resolver->resolve($piece, $location->id)->amount);
        $this->assertNotNull($pack);
        $this->assertSame(5.0, (float) $pack->conversion_quantity);
        $this->assertFalse($pack->is_default_sale_unit);
        $this->assertFalse($pack->is_default_purchase_unit);
        $this->assertSame(16500.0, (float) $pack->mainRetailPrice()->amount);
        $this->assertSame(15000.0, (float) $pack->prices->firstWhere('change_reason', 'Promo mingguan')?->amount);
        $this->assertNotNull($carton);
        $this->assertSame(40.0, (float) $carton->conversion_quantity);
        $this->assertTrue($carton->is_default_purchase_unit);
        $this->assertSame('8996001391056', $carton->barcodes->sole()->barcode);
        $this->assertSame(132000.0, (float) $carton->mainRetailPrice()->amount);
        $locationPrice = $carton->prices->firstWhere('change_reason', 'Harga lokasi');
        $this->assertNotNull($locationPrice);
        $this->assertSame(128000.0, (float) $locationPrice->amount);
        $this->assertSame($location->id, $locationPrice->location_id);
        $this->assertSame(128000.0, (float) $resolver->resolve($carton, $location->id)->amount);
        $this->assertSame('Piece', $singleUnit->name);
        $this->assertSame('PC', $singleUnit->abbreviation);
        $this->assertTrue($singleUnit->is_default_purchase_unit);
        $this->assertCount(1, $singleUnit->prices);
        $this->assertSame(193, ProductUnit::query()->count());
        $this->assertSame(193, ProductBarcode::query()->count());
        $this->assertSame(260, ProductPrice::query()->count());
        $this->assertDatabaseHas('inventory_balances', [
            'business_id' => $business->id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'inventory_location_id' => $inventoryLocation->id,
            'quantity' => 120,
        ]);
        $receiving = StockReceiving::withoutGlobalScopes()->where('business_id', $business->id)->sole();
        $this->assertSame(StockReceiving::REASON_SUPPLIER_PURCHASE, $receiving->reason);
        $this->assertSame(StockReceiving::STATUS_COMPLETED, $receiving->status);
        $this->assertSame(150, $receiving->items()->count());
        $this->assertSame(150, InventoryTransaction::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('type', 'purchase_receipt')
            ->where('destination_location_id', $inventoryLocation->id)
            ->where('reference_type', $receiving->getMorphClass())
            ->where('reference_id', $receiving->id)
            ->count());
        $this->assertSame(150, InventoryTransaction::withoutGlobalScopes()->where('business_id', $business->id)->count());

        $singleUnit->update(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $singleUnitProduct->update(['unit' => 'pcs']);

        $this->artisan('products:seed', ['business_id' => $business->id])->assertSuccessful();

        $this->assertSame(150, Product::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(150, InventoryTransaction::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(1, StockReceiving::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(193, ProductUnit::query()->count());
        $this->assertSame(193, ProductBarcode::query()->count());
        $this->assertSame(260, ProductPrice::query()->count());
        $this->assertDatabaseHas('product_units', [
            'id' => $singleUnit->id,
            'name' => 'Piece',
            'abbreviation' => 'PC',
        ]);

        $rowCounts = [
            ProductUnit::withTrashed()->count(),
            ProductBarcode::withTrashed()->count(),
            ProductPrice::withTrashed()->count(),
        ];
        $this->artisan('products:seed', ['business_id' => $business->id])->assertSuccessful();
        $this->assertSame($rowCounts, [
            ProductUnit::withTrashed()->count(),
            ProductBarcode::withTrashed()->count(),
            ProductPrice::withTrashed()->count(),
        ]);
    }

    public function test_it_requires_an_active_admin_to_record_the_purchase(): void
    {
        [$business] = $this->tenant('Toko Tanpa Admin', withAdmin: false);

        $this->artisan('products:seed', ['business_id' => $business->id])
            ->expectsOutputToContain('tidak memiliki Admin aktif')
            ->assertFailed();

        $this->assertSame(0, Product::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_it_rejects_an_unknown_business(): void
    {
        $this->artisan('products:seed', ['business_id' => 999999])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertFailed();
    }

    /** @return array{Business, Location, InventoryLocation} */
    private function tenant(string $name, bool $withAdmin = true): array
    {
        $business = Business::query()->create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'status' => Business::STATUS_ACTIVE,
        ]);
        $location = Location::withoutGlobalScopes()->create([
            'business_id' => $business->id,
            'name' => 'Lokasi Utama',
            'code' => 'UTAMA',
            'is_active' => true,
        ]);
        app(TenantContext::class)->set($business, $location);
        $inventoryLocation = InventoryLocation::query()->create([
            'business_id' => $business->id,
            'location_id' => $location->id,
            'name' => 'Gudang Utama',
            'code' => 'MAIN',
            'type' => 'store',
            'is_default' => true,
            'is_active' => true,
        ]);

        if ($withAdmin) {
            User::factory()->admin()->create(['business_id' => $business->id]);
        }

        return [$business, $location, $inventoryLocation];
    }
}
