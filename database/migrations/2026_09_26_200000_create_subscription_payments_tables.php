<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_purchases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedInteger('seat_quantity');
            $table->unsignedBigInteger('price_per_seat');
            $table->unsignedBigInteger('price');
            $table->string('currency', 3)->default('IDR');
            $table->string('status', 20)->index();
            $table->string('transaction_number', 20)->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('subscription_purchase_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subscription_purchase_id')->index();
            $table->string('provider', 50)->default('mayar')->index();
            $table->string('status', 50)->default('pending')->index();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('IDR');
            $table->string('mayar_product_id')->nullable()->index();
            $table->string('mayar_link')->nullable();
            $table->string('mayar_transaction_id')->nullable()->index();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('mayar_webhooks', function (Blueprint $table): void {
            $table->id();
            $table->string('event', 100)->nullable()->index();
            $table->string('mayar_product_id')->nullable()->index();
            $table->string('mayar_transaction_id')->nullable()->index();
            $table->json('payload');
            $table->string('status', 50)->default('pending')->index();
            $table->timestamp('processed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mayar_webhooks');
        Schema::dropIfExists('subscription_purchase_payments');
        Schema::dropIfExists('subscription_purchases');
    }
};
