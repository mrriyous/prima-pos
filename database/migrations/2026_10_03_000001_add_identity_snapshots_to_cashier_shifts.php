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
            $table->string('pos_machine_name')->nullable()->after('pos_machine_id');
            $table->string('pos_machine_code')->nullable()->after('pos_machine_name');
            $table->string('cashier_name')->nullable()->after('user_id');
            $table->string('cashier_username')->nullable()->after('cashier_name');
            $table->string('location_name')->nullable()->after('location_id');
            $table->string('location_code', 30)->nullable()->after('location_name');
        });

        DB::table('cashier_shifts')->update([
            'pos_machine_name' => DB::raw('(SELECT name FROM pos_machines WHERE pos_machines.id = cashier_shifts.pos_machine_id)'),
            'pos_machine_code' => DB::raw('(SELECT code FROM pos_machines WHERE pos_machines.id = cashier_shifts.pos_machine_id)'),
            'cashier_name' => DB::raw('(SELECT name FROM users WHERE users.id = cashier_shifts.user_id)'),
            'cashier_username' => DB::raw('(SELECT username FROM users WHERE users.id = cashier_shifts.user_id)'),
            'location_name' => DB::raw('(SELECT name FROM locations WHERE locations.id = cashier_shifts.location_id)'),
            'location_code' => DB::raw('(SELECT code FROM locations WHERE locations.id = cashier_shifts.location_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->dropColumn(['pos_machine_name', 'pos_machine_code', 'cashier_name', 'cashier_username', 'location_name', 'location_code']);
        });
    }
};
