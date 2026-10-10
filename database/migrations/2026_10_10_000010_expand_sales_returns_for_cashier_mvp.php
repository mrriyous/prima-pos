<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->string('status', 30)->default('completed')->after('type')->index();
            $table->uuid('idempotency_key')->nullable()->after('status')->index();
            $table->string('request_fingerprint', 64)->nullable()->after('idempotency_key');
            $table->unsignedBigInteger('cashier_id')->nullable()->after('user_id')->index();
            $table->unsignedBigInteger('approved_by')->nullable()->after('cashier_id')->index();
            $table->text('notes')->nullable()->after('reason');
            $table->string('location_name')->nullable()->after('location_id');
            $table->string('location_code', 30)->nullable()->after('location_name');
            $table->string('cashier_name')->nullable()->after('cashier_id');
            $table->string('cashier_username')->nullable()->after('cashier_name');
            $table->unsignedBigInteger('pos_machine_id')->nullable()->after('cashier_shift_id')->index();
            $table->string('pos_machine_name')->nullable()->after('pos_machine_id');
            $table->string('pos_machine_number', 30)->nullable()->after('pos_machine_name');
            $table->date('local_date')->nullable()->after('processed_at')->index();
            $table->time('local_time')->nullable()->after('local_date');
        });

        Schema::table('sale_return_items', function (Blueprint $table): void {
            $table->decimal('unit_refund_amount', 15, 4)->default(0)->after('quantity');
            $table->string('reason', 30)->nullable()->after('disposition')->index();
            $table->text('notes')->nullable()->after('reason');
            $table->string('invoice_number', 180)->nullable()->after('sale_item_id')->index();
            $table->string('return_number', 180)->nullable()->after('invoice_number')->index();
            $table->string('product_name')->nullable()->after('product_id');
            $table->string('product_sku')->nullable()->after('product_name');
            $table->string('barcode')->nullable()->after('product_sku');
            $table->string('unit_name')->nullable()->after('product_unit_id');
            $table->decimal('original_unit_cost', 15, 4)->default(0)->after('unit_cost');
        });

        Schema::create('sale_return_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_return_id')->index();
            $table->string('invoice_number', 180)->index();
            $table->string('return_number', 180)->index();
            $table->string('payment_method', 30)->index();
            $table->decimal('amount', 15, 2);
            $table->string('status', 20)->index();
            $table->string('reference_number')->nullable();
            $table->timestamp('processed_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_payments');

        Schema::table('sale_return_items', function (Blueprint $table): void {
            $table->dropColumn([
                'unit_refund_amount', 'reason', 'notes', 'invoice_number', 'return_number',
                'product_name', 'product_sku', 'barcode', 'unit_name', 'original_unit_cost',
            ]);
        });

        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->dropColumn([
                'status', 'idempotency_key', 'request_fingerprint', 'cashier_id', 'approved_by', 'notes',
                'location_name', 'location_code', 'cashier_name', 'cashier_username', 'pos_machine_id',
                'pos_machine_name', 'pos_machine_number', 'local_date', 'local_time',
            ]);
        });
    }
};
