<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->string('cashier_username')->nullable()->after('user_id');
            $table->string('location_code', 50)->nullable()->after('location_id');
        });

        DB::table('sales')->update([
            'cashier_username' => DB::raw('(SELECT username FROM users WHERE users.id = sales.user_id)'),
            'location_code' => DB::raw('(SELECT code FROM locations WHERE locations.id = sales.location_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropColumn(['cashier_username', 'location_code']);
        });
    }
};
