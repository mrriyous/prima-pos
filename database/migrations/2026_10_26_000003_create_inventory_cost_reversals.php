<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_cost_settlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('inventory_cost_shortfall_id')->index();
            $table->unsignedBigInteger('receipt_transaction_line_id')->index();
            $table->unsignedBigInteger('correction_transaction_line_id')->index();
            $table->decimal('quantity', 15, 4);
            $table->decimal('disposed_return_quantity', 15, 4)->default(0);
            $table->decimal('disposed_merchandise_value', 18, 2)->default(0);
            $table->decimal('disposed_delivery_value', 18, 2)->default(0);
            foreach (['merchandise_value', 'delivery_value', 'booked_merchandise_value', 'booked_delivery_value'] as $column) {
                $table->decimal($column, 18, 2);
            }
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('inventory_cost_reversals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('sale_return_item_id')->index();
            $table->unsignedBigInteger('inventory_cost_allocation_id')->nullable()->index();
            $table->unsignedBigInteger('inventory_cost_settlement_id')->nullable()->index();
            $table->unsignedBigInteger('inventory_cost_shortfall_id')->nullable()->index();
            $table->decimal('quantity', 15, 4);
            $table->decimal('merchandise_value', 18, 2);
            $table->decimal('delivery_value', 18, 2);
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_cost_reversals');
        Schema::dropIfExists('inventory_cost_settlements');
    }
};
