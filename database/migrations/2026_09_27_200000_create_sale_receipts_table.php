<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_id')->nullable()->index();
            $table->string('invoice_number')->index();
            $table->longText('receipt_text');
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_receipts');
    }
};
