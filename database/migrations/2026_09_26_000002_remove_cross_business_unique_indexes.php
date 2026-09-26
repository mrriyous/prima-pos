<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique('users_username_unique'));
        Schema::table('product_categories', fn (Blueprint $table) => $table->dropUnique('product_categories_slug_unique'));
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique('products_sku_unique');
            $table->dropUnique('products_barcode_unique');
        });
        Schema::table('product_barcodes', fn (Blueprint $table) => $table->dropUnique('product_barcodes_barcode_unique'));
        Schema::table('inventory_locations', fn (Blueprint $table) => $table->dropUnique('inventory_locations_code_unique'));
        Schema::table('inventory_transactions', fn (Blueprint $table) => $table->dropUnique('inventory_transactions_transaction_number_unique'));
        Schema::table('invoice_sequences', fn (Blueprint $table) => $table->dropUnique('invoice_sequences_sequence_date_unique'));
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropUnique('sales_invoice_number_unique');
            $table->dropUnique('sales_idempotency_key_unique');
        });
    }

    public function down(): void
    {
        // Tenant-aware uniqueness is intentionally enforced in application code.
    }
};
