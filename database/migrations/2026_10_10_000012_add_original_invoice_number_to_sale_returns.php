<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->string('original_invoice_number', 180)->nullable()->after('receipt_number')->index();
        });

        DB::table('sale_returns')
            ->select(['id', 'sale_id'])
            ->orderBy('id')
            ->each(function (object $saleReturn): void {
                $invoiceNumber = DB::table('sales')
                    ->where('id', $saleReturn->sale_id)
                    ->value('invoice_number');

                if ($invoiceNumber !== null) {
                    DB::table('sale_returns')
                        ->where('id', $saleReturn->id)
                        ->update(['original_invoice_number' => $invoiceNumber]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->dropColumn('original_invoice_number');
        });
    }
};
