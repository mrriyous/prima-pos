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
            $table->decimal('real_price', 15, 2)->nullable()->after('unit_price');
            $table->boolean('is_price_override')->default(false)->after('real_price')->index();
        });

        DB::table('sale_items')->update(['real_price' => DB::raw('unit_price')]);
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropIndex(['is_price_override']);
            $table->dropColumn(['real_price', 'is_price_override']);
        });
    }
};
