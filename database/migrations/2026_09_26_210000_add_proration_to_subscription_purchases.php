<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_purchases', function (Blueprint $table): void {
            $table->string('purchase_type', 30)->default('activation')->index();
            $table->unsignedInteger('previous_seat_quantity')->default(0);
            $table->unsignedInteger('seat_delta')->default(0);
            $table->unsignedInteger('proration_days')->nullable();
            $table->unsignedInteger('billing_period_days')->nullable();
            $table->timestamp('billing_period_starts_at')->nullable();
            $table->timestamp('billing_period_ends_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_purchases', function (Blueprint $table): void {
            $table->dropIndex(['purchase_type']);
            $table->dropIndex(['billing_period_ends_at']);
            $table->dropColumn([
                'purchase_type',
                'previous_seat_quantity',
                'seat_delta',
                'proration_days',
                'billing_period_days',
                'billing_period_starts_at',
                'billing_period_ends_at',
            ]);
        });
    }
};
