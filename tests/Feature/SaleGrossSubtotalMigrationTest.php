<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SaleGrossSubtotalMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_sales_move_their_subtotal_after_item_discounts(): void
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_10_10_000001_add_gross_subtotal_to_sales.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('sales', 'gross_subtotal'));

        $id = DB::table('sales')->insertGetId([
            'invoice_number' => 'UTAMAPOS012609220001',
            'cashier_shift_id' => 1,
            'user_id' => 1,
            'status' => 'completed',
            'subtotal' => 25000,
            'discount' => 3000,
            'item_discount_amount' => 1000,
            'receipt_discount_amount' => 2000,
            'total' => 22000,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertDatabaseHas('sales', [
            'id' => $id,
            'gross_subtotal' => 25000,
            'item_discount_amount' => 1000,
            'subtotal' => 24000,
            'total' => 22000,
        ]);

        $migration->down();
        $this->assertDatabaseHas('sales', ['id' => $id, 'subtotal' => 25000]);
    }
}
