<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opnames', function (Blueprint $table): void {
            $table->string('number')->nullable()->index()->after('business_id');
        });

        $sequences = [];
        DB::table('stock_opnames')->orderBy('id')->select(['id', 'created_at'])->each(function (object $opname) use (&$sequences): void {
            $prefix = 'SO-'.Carbon::parse($opname->created_at)->format('Ymd').'-';
            $sequences[$prefix] = ($sequences[$prefix] ?? 0) + 1;
            DB::table('stock_opnames')->where('id', $opname->id)->update([
                'number' => $prefix.str_pad((string) $sequences[$prefix], 4, '0', STR_PAD_LEFT),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('stock_opnames', function (Blueprint $table): void {
            $table->dropIndex(['number']);
            $table->dropColumn('number');
        });
    }
};
