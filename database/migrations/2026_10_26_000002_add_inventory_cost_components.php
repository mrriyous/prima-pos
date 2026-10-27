<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_balances', function (Blueprint $table): void {
            $table->decimal('merchandise_value', 18, 2)->default(0);
            $table->decimal('delivery_value', 18, 2)->default(0);
            $table->boolean('cost_layers_initialized')->default(false);
            $table->decimal('last_merchandise_unit_cost', 15, 4)->default(0);
            $table->decimal('last_delivery_unit_cost', 15, 4)->default(0);
            $table->boolean('has_cost_basis')->default(false);
        });
        foreach (['inventory_transaction_lines', 'sale_items', 'sale_return_items'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedBigInteger('inventory_costing_policy_id')->nullable()->index();
                $table->string('costing_method', 10)->nullable();
                $table->decimal('merchandise_cost_total', 18, 2)->default(0);
                $table->decimal('delivery_cost_total', 18, 2)->default(0);
            });
        }
        Schema::table('sale_items', function (Blueprint $table): void {
            $table->decimal('unit_cost', 15, 4)->nullable()->default(null)->change();
            $table->decimal('cost_total', 18, 2)->nullable()->default(null)->change();
            $table->decimal('gross_profit', 18, 2)->nullable()->default(null)->change();
            $table->decimal('merchandise_cost_total', 18, 2)->nullable()->default(null)->change();
            $table->decimal('delivery_cost_total', 18, 2)->nullable()->default(null)->change();
            $table->unsignedBigInteger('inventory_transaction_line_id')->nullable()->index();
            $table->string('costing_status', 20)->default('pending')->index();
            $table->timestamp('costed_at')->nullable();
        });
        Schema::table('stock_receivings', function (Blueprint $table): void {
            $table->decimal('delivery_cost', 18, 2)->default(0);
        });
        Schema::table('stock_receiving_items', function (Blueprint $table): void {
            $table->decimal('allocated_delivery_cost', 18, 2)->default(0);
        });
        Schema::create('inventory_cost_shortfalls', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('inventory_balance_id')->index();
            $table->unsignedBigInteger('inventory_transaction_line_id')->index();
            $table->unsignedBigInteger('sale_item_id')->nullable()->index();
            $table->decimal('remaining_quantity', 15, 4);
            $table->decimal('merchandise_value', 18, 2);
            $table->decimal('delivery_value', 18, 2);
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_cost_shortfalls');
        Schema::table('stock_receiving_items', fn (Blueprint $table) => $table->dropColumn('allocated_delivery_cost'));
        Schema::table('stock_receivings', fn (Blueprint $table) => $table->dropColumn('delivery_cost'));
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn(['costing_status', 'costed_at', 'inventory_transaction_line_id']));
        foreach (['inventory_transaction_lines', 'sale_items', 'sale_return_items'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['inventory_costing_policy_id', 'costing_method', 'merchandise_cost_total', 'delivery_cost_total']));
        }
        Schema::table('inventory_balances', fn (Blueprint $table) => $table->dropColumn(['merchandise_value', 'delivery_value', 'cost_layers_initialized', 'last_merchandise_unit_cost', 'last_delivery_unit_cost', 'has_cost_basis']));
    }
};
