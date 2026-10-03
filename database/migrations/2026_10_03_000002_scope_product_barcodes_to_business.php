<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_barcodes', function (Blueprint $table): void {
            $table->unsignedBigInteger('business_id')->nullable()->after('id')->index();
        });

        DB::table('product_barcodes')->update([
            'business_id' => DB::raw('(select products.business_id from products where products.id = product_barcodes.product_id)'),
        ]);

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['barcode', 'selling_price']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('barcode')->nullable()->after('sku');
            $table->decimal('selling_price', 15, 2)->default(0)->after('cost_price');
        });

        Schema::table('product_barcodes', function (Blueprint $table): void {
            $table->dropColumn('business_id');
        });
    }
};
