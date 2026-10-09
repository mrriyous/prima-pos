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
            $table->decimal('gross_subtotal', 15, 2)->default(0)->after('status');
        });

        DB::table('sales')->update([
            'gross_subtotal' => DB::raw('subtotal'),
            'subtotal' => DB::raw('subtotal - item_discount_amount'),
        ]);
    }

    public function down(): void
    {
        DB::table('sales')->update(['subtotal' => DB::raw('gross_subtotal')]);

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn('gross_subtotal');
        });
    }
};
