<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 20)->default('cashier')->after('email')->index();
        });

        $ownerId = DB::table('users')->orderBy('id')->value('id');
        if ($ownerId !== null) {
            DB::table('users')->where('id', $ownerId)->update(['role' => 'manager']);
        }

        Schema::create('invoice_sequences', function (Blueprint $table): void {
            $table->id();
            $table->date('sequence_date')->unique();
            $table->unsignedInteger('current_value')->default(0);
            $table->timestamps();
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->uuid('idempotency_key')->nullable()->after('invoice_number')->unique();
            $table->string('checkout_fingerprint', 64)->nullable()->after('idempotency_key');
            $table->decimal('refunded_amount', 15, 2)->default(0)->after('total');
        });

        Schema::create('sale_returns', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_id')->index();
            $table->unsignedBigInteger('cashier_shift_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 20)->index();
            $table->string('refund_method', 30);
            $table->decimal('total_amount', 15, 2);
            $table->text('reason');
            $table->timestamp('processed_at')->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('sale_return_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_return_id')->index();
            $table->unsignedBigInteger('sale_item_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('product_unit_id')->nullable()->index();
            $table->decimal('quantity', 15, 4);
            $table->decimal('base_quantity', 15, 4);
            $table->decimal('refund_amount', 15, 2);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('cost_total', 18, 2);
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['idempotency_key', 'checkout_fingerprint', 'refunded_amount']);
        });

        Schema::dropIfExists('invoice_sequences');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }
};
