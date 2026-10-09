<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_prices', function (Blueprint $table): void {
            $table->decimal('amount_wholesale', 15, 2)->nullable()->after('amount');
        });

        DB::table('product_prices')->update(['amount_wholesale' => DB::raw('amount')]);

        Schema::table('product_prices', function (Blueprint $table): void {
            $table->decimal('amount_wholesale', 15, 2)->nullable(false)->change();
            $table->dropIndex('product_prices_scope_starts_index');
            $table->dropIndex(['price_type']);
        });
        Schema::table('product_prices', function (Blueprint $table): void {
            $table->dropColumn('price_type');
            $table->index(['product_unit_id', 'location_id', 'starts_at'], 'product_prices_scope_starts_index');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->string('price_type', 20)->default('retail')->after('product_price_id');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('price_type'));

        Schema::table('product_prices', function (Blueprint $table): void {
            $table->dropIndex('product_prices_scope_starts_index');
        });
        Schema::table('product_prices', function (Blueprint $table): void {
            $table->string('price_type', 30)->default('retail')->after('is_main_price')->index();
            $table->dropColumn('amount_wholesale');
            $table->index(['product_unit_id', 'location_id', 'price_type', 'starts_at'], 'product_prices_scope_starts_index');
        });
    }
};
