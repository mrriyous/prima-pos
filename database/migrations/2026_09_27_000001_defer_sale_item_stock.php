<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->renameColumn('conversion_quantity', 'unit_conversion');
            $table->renameColumn('base_quantity', 'quantity_in_base_unit');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->boolean('stock_processed')->default(false)->after('gross_profit');
            $table->timestamp('stock_processed_at')->nullable()->after('stock_processed');
            $table->index(['stock_processed', 'sale_id']);
        });

        // Stock for existing sales was deducted at checkout.
        DB::table('sale_items')->update([
            'stock_processed' => true,
            'stock_processed_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropIndex(['stock_processed', 'sale_id']);
            $table->dropColumn(['stock_processed', 'stock_processed_at']);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->renameColumn('unit_conversion', 'conversion_quantity');
            $table->renameColumn('quantity_in_base_unit', 'base_quantity');
        });
    }
};
