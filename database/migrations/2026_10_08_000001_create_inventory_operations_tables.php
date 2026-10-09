<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_receivings', function (Blueprint $table): void {
            $table->string('supplier_name')->nullable()->after('reason');
        });
        Schema::table('inventory_transactions', function (Blueprint $table): void {
            $table->string('idempotency_key')->nullable()->unique()->after('reference_id');
        });

        Schema::create('stock_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('location_id')->index();
            $table->string('number')->unique();
            $table->string('reason', 40)->index();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->index();
            $table->timestamp('completed_at');
            $table->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('stock_adjustment_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('product_unit_id')->index();
            $table->decimal('quantity', 15, 4);
            $table->decimal('base_quantity', 15, 4);
            $table->decimal('old_stock', 15, 4);
            $table->decimal('new_stock', 15, 4);
            $table->timestamps();
            $table->unique(['stock_adjustment_id', 'product_unit_id'], 'stock_adjustment_unit_unique');
        });

        Schema::create('stock_opnames', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->string('scope_type', 30);
            $table->boolean('include_subcategories')->default(false);
            $table->json('scope_data');
            $table->string('assignment_mode', 20);
            $table->json('assignment_plan')->nullable();
            $table->unsignedBigInteger('created_by')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opname_locations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('stock_opname_id')->index();
            $table->unsignedBigInteger('location_id')->index();
            $table->unsignedBigInteger('inventory_location_id')->index();
            $table->string('status', 30)->default('ready')->index();
            $table->timestamp('snapshot_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable()->index();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['stock_opname_id', 'location_id']);
        });

        Schema::create('stock_opname_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('stock_opname_location_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('base_unit_id')->nullable()->index();
            $table->json('unit_conversions');
            $table->decimal('system_qty_snapshot', 15, 4);
            $table->string('status', 30)->default('pending')->index();
            $table->timestamps();
            $table->unique(['stock_opname_location_id', 'product_id'], 'stock_opname_location_product_unique');
        });

        Schema::create('stock_opname_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('stock_opname_location_id')->index();
            $table->unsignedBigInteger('cashier_id')->index();
            $table->unsignedInteger('round_number')->default(1);
            $table->string('status', 30)->default('assigned')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
            $table->index(['cashier_id', 'status']);
        });

        Schema::create('stock_opname_assignment_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assignment_id')->index();
            $table->unsignedBigInteger('stock_opname_item_id')->index();
            $table->string('count_status', 30)->default('pending')->index();
            $table->decimal('counted_base_qty', 15, 4)->nullable();
            $table->unsignedBigInteger('counted_by')->nullable()->index();
            $table->timestamp('counted_at')->nullable();
            $table->text('exclusion_reason')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['assignment_id', 'stock_opname_item_id'], 'stock_opname_assignment_item_unique');
        });

        Schema::create('stock_opname_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('stock_opname_id')->index();
            $table->unsignedBigInteger('actor_id')->index();
            $table->string('action', 60)->index();
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_audit_logs');
        Schema::dropIfExists('stock_opname_assignment_items');
        Schema::dropIfExists('stock_opname_assignments');
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opname_locations');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_adjustment_items');
        Schema::dropIfExists('stock_adjustments');

        Schema::table('inventory_transactions', function (Blueprint $table): void {
            $table->dropColumn('idempotency_key');
        });

        Schema::table('stock_receivings', function (Blueprint $table): void {
            $table->dropColumn('supplier_name');
        });
    }
};
