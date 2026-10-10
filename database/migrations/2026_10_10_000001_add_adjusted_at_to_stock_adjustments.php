<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->timestamp('adjusted_at')->nullable()->after('reason')->index();
        });

        DB::table('stock_adjustments')->update(['adjusted_at' => DB::raw('COALESCE(completed_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->dropIndex(['adjusted_at']);
            $table->dropColumn('adjusted_at');
        });
    }
};
