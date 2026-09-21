<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->decimal('receipt_discount_percentage', 8, 4)->nullable()->after('receipt_discount_amount');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->decimal('discount_percentage', 8, 4)->nullable()->after('gross_subtotal');
            $table->decimal('total_discount_amount', 15, 2)->default(0)->after('receipt_discount_amount');
        });

        DB::table('sale_items')->update([
            'total_discount_amount' => DB::raw('discount_amount'),
            'discount_amount' => DB::raw('manual_discount_amount'),
        ]);
    }

    public function down(): void
    {
        DB::table('sale_items')->update([
            'discount_amount' => DB::raw('total_discount_amount'),
        ]);

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn(['discount_percentage', 'total_discount_amount']);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn('receipt_discount_percentage');
        });
    }
};
