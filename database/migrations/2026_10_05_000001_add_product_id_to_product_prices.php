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
            $table->unsignedBigInteger('product_id')->nullable()->after('id')->index();
        });

        DB::table('product_prices')->update([
            'product_id' => DB::raw('(select product_units.product_id from product_units where product_units.id = product_prices.product_unit_id)'),
        ]);

        Schema::table('product_prices', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_prices', function (Blueprint $table): void {
            $table->dropIndex(['product_id']);
            $table->dropColumn('product_id');
        });
    }
};
