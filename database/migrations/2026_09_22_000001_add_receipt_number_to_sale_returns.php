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
            $table->string('receipt_number', 180)->nullable()->after('id')->index();
        });

        DB::table('sale_returns')->orderBy('id')->each(function (object $saleReturn): void {
            DB::table('sale_returns')->where('id', $saleReturn->id)->update([
                'receipt_number' => 'RET'.str_pad((string) $saleReturn->id, 10, '0', STR_PAD_LEFT),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->dropColumn('receipt_number');
        });
    }
};
