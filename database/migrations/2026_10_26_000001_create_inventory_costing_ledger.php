<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_costing_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('method', 10);
            $table->timestamp('effective_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('inventory_cost_layers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('inventory_balance_id')->index();
            $table->unsignedBigInteger('source_transaction_line_id')->nullable()->index();
            $table->decimal('original_quantity', 15, 4);
            $table->decimal('remaining_quantity', 15, 4);
            foreach (['original_merchandise_value', 'original_delivery_value', 'merchandise_value', 'delivery_value'] as $column) {
                $table->decimal($column, 18, 2)->default(0);
            }
            $table->timestamps();
            $table->softDeletes()->index();
            $table->index(['inventory_balance_id', 'remaining_quantity', 'id'], 'cost_layers_open_index');
        });
        Schema::create('inventory_cost_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('inventory_transaction_line_id')->index();
            $table->unsignedBigInteger('inventory_cost_layer_id')->index();
            $table->decimal('quantity', 15, 4);
            foreach (['merchandise_cost_total', 'delivery_cost_total', 'removed_merchandise_value', 'removed_delivery_value'] as $column) {
                $table->decimal($column, 18, 2)->default(0);
            }
            $table->timestamps();
            $table->softDeletes()->index();
        });
        Schema::create('inventory_layer_value_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('inventory_cost_layer_id')->index('layer_adjustments_layer_index');
            $table->unsignedBigInteger('inventory_transaction_line_id')->index('layer_adjustments_line_index');
            $table->unsignedBigInteger('inventory_costing_policy_id')->index('layer_adjustments_policy_index');
            $table->decimal('merchandise_delta', 18, 2);
            $table->decimal('delivery_delta', 18, 2);
            $table->string('reason', 40);
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_layer_value_adjustments');
        Schema::dropIfExists('inventory_cost_allocations');
        Schema::dropIfExists('inventory_cost_layers');
        Schema::dropIfExists('inventory_costing_policies');
    }
};
