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
            $table->unsignedBigInteger('location_id')->nullable()->after('product_unit_id')->index();
            $table->string('change_reason')->nullable()->after('ends_at');
            $table->unsignedBigInteger('created_by')->nullable()->after('change_reason')->index();
            $table->index(['product_unit_id', 'location_id', 'price_type', 'starts_at'], 'product_prices_scope_starts_index');
        });

        $now = now();
        $legacyPrices = DB::table('product_prices')
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->orderBy('product_unit_id')
            ->orderBy('price_type')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (object $price): string => $price->product_unit_id.'|'.$price->price_type);

        foreach ($legacyPrices as $prices) {
            $prices = $prices->values();
            $lastIndex = $prices->count() - 1;

            foreach ($prices as $index => $price) {
                $startsAt = $price->starts_at ?? $price->created_at ?? $now;
                $next = $prices->get($index + 1);

                DB::table('product_prices')->where('id', $price->id)->update([
                    'starts_at' => $startsAt,
                    'ends_at' => $next === null
                        ? $price->ends_at
                        : ($next->starts_at ?? $next->created_at ?? $startsAt),
                    'is_active' => $index === $lastIndex,
                ]);
            }
        }

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_price_id')->nullable()->after('product_unit_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('product_price_id'));
        Schema::table('product_prices', function (Blueprint $table): void {
            $table->dropIndex('product_prices_scope_starts_index');
            $table->dropColumn(['location_id', 'change_reason', 'created_by']);
        });
    }
};
