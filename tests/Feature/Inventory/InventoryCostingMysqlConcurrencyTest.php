<?php

namespace Tests\Feature\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryCostAllocation;
use App\Models\InventoryCostingPolicy;
use App\Models\User;
use App\Services\Inventory\InventoryCostingPolicyService;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Run only against the named disposable local database; never resets application data. */
class InventoryCostingMysqlConcurrencyTest extends TestCase
{
    public function test_method_change_waits_for_the_inventory_posting_business_lock(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires isolated MySQL for real row-lock semantics.');
        }
        $this->assertSame('prima_costing_verification_20261026', DB::connection()->getDatabaseName(), 'Refusing to migrate a non-verification database.');
        $this->assertContains(config('database.connections.mysql.host'), ['localhost', '127.0.0.1']);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $user = User::factory()->admin()->create();
        $policies = app(InventoryCostingPolicyService::class);
        $initial = $policies->change($user, 'mav');
        config(['database.connections.costing_secondary' => config('database.connections.mysql')]);
        $primary = DB::connection('mysql');
        $secondary = DB::connection('costing_secondary');
        $secondary->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $primary->beginTransaction();
        $policies->lockedCurrent($user->business_id, $user->id);
        $timedOut = false;
        try {
            DB::setDefaultConnection('costing_secondary');
            $policies->change($user, 'fifo');
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
            $timedOut = true;
        } finally {
            DB::setDefaultConnection('mysql');
            $primary->rollBack();
            DB::disconnect('costing_secondary');
        }
        $this->assertTrue($timedOut, 'A policy change must not pass an active posting lock.');
        $this->assertNull($initial->fresh()->ended_at);
        $next = $policies->change($user, 'fifo');
        $this->assertSame('fifo', $next->method);
        $this->assertNotNull($initial->fresh()->ended_at);
        $this->assertSame(1, InventoryCostingPolicy::withoutGlobalScopes()->where('business_id', $user->business_id)->whereNull('ended_at')->count());

        $product = $this->seedProduct(['name' => 'Concurrent', 'sku' => 'MYSQL-LOCK', 'cost_price' => 1000, 'selling_price' => 2000, 'stock_quantity' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $inventory = app(InventoryService::class);
        $location = $inventory->defaultLocation();
        $unit = $product->units()->firstOrFail();
        $inventory->receive($user, $product, $location, $unit, 1, 1000);
        $secondary = DB::connection('costing_secondary');
        $secondary->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $primary->beginTransaction();
        $inventory->issue($user, $product, $location, $unit, 1);
        $timedOut = false;
        try {
            DB::setDefaultConnection('costing_secondary');
            $inventory->issue($user, $product, $location, $unit, 1);
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
            $timedOut = true;
        } finally {
            DB::setDefaultConnection('mysql');
            $primary->commit();
            DB::disconnect('costing_secondary');
        }
        $this->assertTrue($timedOut);
        $this->assertEquals(0, InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame(1, InventoryCostAllocation::withoutGlobalScopes()->count());
        try {
            $inventory->issue($user, $product, $location, $unit, 1);
            $this->fail('A retry cannot allocate the exhausted layer again.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
    }
}
