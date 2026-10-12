<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->string('close_method', 20)->nullable()->after('status');
        });

        // Only a counted close saves a Z-Report. Closed rows without one stay null:
        // before Z-Reports existed, a counted close and a force stop looked identical.
        DB::table('cashier_shifts')
            ->where('status', 'closed')
            ->whereNotNull('z_report')
            ->update(['close_method' => 'counted']);
    }

    public function down(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->dropColumn('close_method');
        });
    }
};
