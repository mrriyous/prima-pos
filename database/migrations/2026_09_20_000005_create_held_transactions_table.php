<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('held_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pos_machine_id')->index();
            $table->unsignedBigInteger('cashier_shift_id')->index();
            $table->unsignedBigInteger('held_by_user_id')->index();
            $table->unsignedBigInteger('recalled_by_user_id')->nullable()->index();
            $table->string('status', 20)->index();
            $table->json('cart_state');
            $table->unsignedInteger('item_count');
            $table->decimal('total', 15, 2);
            $table->timestamp('held_at')->index();
            $table->timestamp('recalled_at')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('held_transactions');
    }
};
