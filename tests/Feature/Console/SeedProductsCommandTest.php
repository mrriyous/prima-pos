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
        $carton = $units->firstWhere('abbreviation', 'DUS');
        $singleUnitProduct = Product::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('sku', 'MKN-002')
            ->firstOrFail();
        $singleUnit = $singleUnitProduct->units()->firstOrFail();

        $this->assertSame(50, Product::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(0, Product::withoutGlobalScopes()->where('business_id', $otherBusiness->id)->count());
        $this->assertSame(7, ProductCategory::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertCount(2, $units);
        $this->assertNotNull($piece);
        $this->assertSame('Piece', $piece->name);
        $this->assertSame('PC', $piece->abbreviation);
        $this->assertTrue($piece->is_default_sale_unit);
        $this->assertFalse($piece->is_default_purchase_unit);
        $this->assertSame('8996001301055', $piece->barcodes->sole()->barcode);
        $this->assertSame(3500.0, (float) $piece->prices->sole()->amount);
        $this->assertNotNull($carton);
        $this->assertSame(40.0, (float) $carton->conversion_quantity);
        $this->assertTrue($carton->is_default_purchase_unit);
        $this->assertSame('8996001391056', $carton->barcodes->sole()->barcode);
        $this->assertSame(132000.0, (float) $carton->prices->sole()->amount);
        $this->assertSame('Piece', $singleUnit->name);
        $this->assertSame('PC', $singleUnit->abbreviation);
        $this->assertTrue($singleUnit->is_default_purchase_unit);
        $this->assertSame(53, ProductUnit::query()->count());
        $this->assertSame(53, ProductBarcode::query()->count());
        $this->assertSame(53, ProductPrice::query()->count());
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
        $this->assertSame(50, $receiving->items()->count());
        $this->assertSame(50, InventoryTransaction::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('type', 'purchase_receipt')
            ->where('destination_location_id', $inventoryLocation->id)
            ->where('reference_type', $receiving->getMorphClass())
            ->where('reference_id', $receiving->id)
            ->count());
        $this->assertSame(50, InventoryTransaction::withoutGlobalScopes()->where('business_id', $business->id)->count());

        $singleUnit->update(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $singleUnitProduct->update(['unit' => 'pcs']);

        $this->artisan('products:seed', ['business_id' => $business->id])->assertSuccessful();

        $this->assertSame(50, Product::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(50, InventoryTransaction::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(1, StockReceiving::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(53, ProductUnit::query()->count());
        $this->assertSame(53, ProductBarcode::query()->count());
        $this->assertSame(53, ProductPrice::query()->count());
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
