<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('name');
            $table->string('abbreviation', 20);
            $table->decimal('conversion_quantity', 15, 4)->default(1);
            $table->boolean('is_base_unit')->default(false);
            $table->boolean('is_default_sale_unit')->default(false);
            $table->boolean('is_default_purchase_unit')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('product_barcodes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('product_unit_id')->index();
            $table->string('barcode')->unique();
            $table->string('barcode_type', 30)->default('ean');
            $table->string('label')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('product_prices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_unit_id')->index();
            $table->string('price_type', 30)->default('retail')->index();
            $table->decimal('amount', 15, 2);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('inventory_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('type', 30)->default('store');
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('inventory_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('inventory_location_id')->index();
            $table->decimal('quantity', 15, 4)->default(0);
            $table->decimal('average_cost', 15, 4)->default(0);
            $table->decimal('stock_value', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'inventory_location_id']);
        });
        Schema::create('inventory_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_number')->unique();
            $table->string('type', 40)->index();
            $table->unsignedBigInteger('source_location_id')->nullable()->index();
            $table->unsignedBigInteger('destination_location_id')->nullable()->index();
            $table->nullableMorphs('reference');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamp('occurred_at')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('inventory_transaction_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inventory_transaction_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('product_unit_id')->nullable()->index();
            $table->decimal('quantity', 15, 4);
            $table->decimal('base_quantity', 15, 4);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('total_cost', 18, 2);
            $table->decimal('balance_quantity_after', 15, 4);
            $table->decimal('average_cost_after', 15, 4);
            $table->timestamps();
        });
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_unit_id')->nullable()->after('product_id')->index();
            $table->string('barcode')->nullable()->after('product_sku');
            $table->string('unit_name')->nullable()->after('barcode');
            $table->decimal('conversion_quantity', 15, 4)->default(1)->after('unit_name');
            $table->decimal('base_quantity', 15, 4)->default(0)->after('quantity');
            $table->decimal('gross_subtotal', 15, 2)->default(0)->after('subtotal');
            $table->decimal('discount_amount', 15, 2)->default(0)->after('gross_subtotal');
            $table->decimal('net_subtotal', 15, 2)->default(0)->after('discount_amount');
            $table->decimal('unit_cost', 15, 4)->default(0)->after('net_subtotal');
            $table->decimal('cost_total', 18, 2)->default(0)->after('unit_cost');
            $table->decimal('gross_profit', 18, 2)->default(0)->after('cost_total');
        });

        $now = now();
        $locationId = DB::table('inventory_locations')->insertGetId(['name' => 'Toko Utama', 'code' => 'MAIN', 'type' => 'store', 'is_default' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        foreach (DB::table('products')->whereNull('deleted_at')->orderBy('id')->get() as $product) {
            $unitId = DB::table('product_units')->insertGetId(['product_id' => $product->id, 'name' => $product->unit, 'abbreviation' => $product->unit, 'conversion_quantity' => 1, 'is_base_unit' => true, 'is_default_sale_unit' => true, 'is_default_purchase_unit' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            if ($product->barcode) {
                DB::table('product_barcodes')->insert(['product_id' => $product->id, 'product_unit_id' => $unitId, 'barcode' => $product->barcode, 'barcode_type' => 'ean', 'is_primary' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('product_prices')->insert(['product_unit_id' => $unitId, 'price_type' => 'retail', 'amount' => $product->selling_price, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('inventory_balances')->insert(['product_id' => $product->id, 'inventory_location_id' => $locationId, 'quantity' => $product->stock_quantity, 'average_cost' => $product->cost_price, 'stock_value' => $product->stock_quantity * $product->cost_price, 'created_at' => $now, 'updated_at' => $now]);
            if ((float) $product->stock_quantity > 0) {
                $transactionId = DB::table('inventory_transactions')->insertGetId(['transaction_number' => 'OPEN-'.$product->id, 'type' => 'opening_balance', 'destination_location_id' => $locationId, 'occurred_at' => $now, 'notes' => 'Migrasi stok awal produk', 'created_at' => $now, 'updated_at' => $now]);
                DB::table('inventory_transaction_lines')->insert(['inventory_transaction_id' => $transactionId, 'product_id' => $product->id, 'product_unit_id' => $unitId, 'quantity' => $product->stock_quantity, 'base_quantity' => $product->stock_quantity, 'unit_cost' => $product->cost_price, 'total_cost' => $product->stock_quantity * $product->cost_price, 'balance_quantity_after' => $product->stock_quantity, 'average_cost_after' => $product->cost_price, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn(['product_unit_id', 'barcode', 'unit_name', 'conversion_quantity', 'base_quantity', 'gross_subtotal', 'discount_amount', 'net_subtotal', 'unit_cost', 'cost_total', 'gross_profit']));
        Schema::dropIfExists('inventory_transaction_lines');
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('inventory_locations');
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('product_units');
    }
};
