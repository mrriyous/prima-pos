<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_receivings', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->dateTime('received_at');
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->string('status')->default('draft');
            $table->dateTime('completed_at')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('stock_receiving_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_receiving_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id');
            $table->decimal('quantity', 16, 4);
            $table->decimal('base_quantity', 16, 4)->default(0);
            $table->decimal('old_stock', 16, 4)->nullable();
            $table->decimal('new_stock', 16, 4)->nullable();
            $table->decimal('unit_cost', 16, 4)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_receiving_items');
        Schema::dropIfExists('stock_receivings');
    }
};
