<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_print_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_number', 40)->nullable()->index();
            $table->unsignedBigInteger('created_by')->index();
            $table->unsignedBigInteger('reprint_of_id')->nullable()->index();
            $table->string('label_type', 40)->index();
            $table->string('template', 40);
            $table->decimal('label_width_mm', 8, 2);
            $table->decimal('label_height_mm', 8, 2);
            $table->json('options');
            $table->unsignedInteger('item_count');
            $table->unsignedInteger('total_labels');
            $table->timestamp('generated_at')->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });

        Schema::create('label_print_batch_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('label_print_batch_id')->index();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->unsignedBigInteger('product_unit_id')->nullable()->index();
            $table->string('product_name');
            $table->string('unit_name', 100);
            $table->string('unit_abbreviation', 20);
            $table->string('sku', 100);
            $table->string('barcode', 100)->nullable();
            $table->string('barcode_symbology', 30)->nullable();
            $table->decimal('sale_price', 15, 2);
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_print_batch_items');
        Schema::dropIfExists('label_print_batches');
    }
};
