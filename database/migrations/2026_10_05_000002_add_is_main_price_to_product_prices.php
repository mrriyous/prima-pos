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
            $table->boolean('is_main_price')->default(false)->after('location_id');
        });

        DB::table('product_prices')->whereNull('location_id')->update(['is_main_price' => true]);
    }

    public function down(): void
    {
        Schema::table('product_prices', function (Blueprint $table): void {
            $table->dropColumn('is_main_price');
        });
    }
};
