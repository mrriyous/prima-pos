<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('average_cost_price', 15, 4)->default(0);
        });

        // Existing cost_price values are the moving average copied from inventory.
        DB::table('products')->update([
            'average_cost_price' => DB::raw('cost_price'),
        ]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('average_cost_price');
        });
    }
};
