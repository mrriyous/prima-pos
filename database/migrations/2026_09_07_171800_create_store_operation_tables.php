<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->softDeletes()->index();
        });

        Schema::create('cash_registers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('cashier_shifts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('cash_register_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('status', 20)->index();
            $table->decimal('opening_balance', 15, 2);
            $table->timestamp('opened_at')->index();
            $table->decimal('closing_counted_balance', 15, 2)->nullable();
            $table->decimal('expected_closing_balance', 15, 2)->nullable();
            $table->decimal('difference', 15, 2)->nullable();
            $table->text('closing_notes')->nullable();
            $table->timestamp('closed_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('cashier_shift_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 20)->index();
            $table->decimal('amount', 15, 2);
            $table->string('reason');
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cashier_shifts');
        Schema::dropIfExists('cash_registers');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
