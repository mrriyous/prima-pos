<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_units', function (Blueprint $table): void {
            $table->boolean('allows_decimal_quantity')->default(false)->after('conversion_quantity');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->decimal('quantity', 15, 4)->change();
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->unsignedInteger('quantity')->change();
        });

        Schema::table('product_units', function (Blueprint $table): void {
            $table->dropColumn('allows_decimal_quantity');
        });
    }
};
