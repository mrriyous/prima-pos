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
            $table->decimal('item_discount_amount', 15, 2)->default(0)->after('discount');
            $table->decimal('receipt_discount_amount', 15, 2)->default(0)->after('item_discount_amount');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->decimal('manual_discount_amount', 15, 2)->default(0)->after('gross_subtotal');
            $table->string('discount_reason')->nullable()->after('manual_discount_amount');
            $table->decimal('receipt_discount_amount', 15, 2)->default(0)->after('discount_reason');
        });

        DB::table('sales')->update([
            'receipt_discount_amount' => DB::raw('discount'),
        ]);
        DB::table('sale_items')->update([
            'receipt_discount_amount' => DB::raw('discount_amount'),
        ]);
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn(['manual_discount_amount', 'discount_reason', 'receipt_discount_amount']);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['item_discount_amount', 'receipt_discount_amount']);
        });
    }
};
