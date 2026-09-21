<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('cash_registers', 'pos_machines');

        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->renameColumn('cash_register_id', 'pos_machine_id');
            $table->renameColumn('active_register_key', 'active_machine_key');
        });

        DB::table('cashier_shifts')
            ->whereNotNull('active_machine_key')
            ->update(['active_machine_key' => DB::raw("replace(active_machine_key, 'register:', 'pos-machine:')")]);
    }

    public function down(): void
    {
        DB::table('cashier_shifts')
            ->whereNotNull('active_machine_key')
            ->update(['active_machine_key' => DB::raw("replace(active_machine_key, 'pos-machine:', 'register:')")]);

        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->renameColumn('pos_machine_id', 'cash_register_id');
            $table->renameColumn('active_machine_key', 'active_register_key');
        });

        Schema::rename('pos_machines', 'cash_registers');
    }
};
