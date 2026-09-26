<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->timestamp('device_assigned_at')->nullable()->after('device_token_expires_at');
        });

        DB::table('pos_machines')
            ->whereNotNull('device_installation_hash')
            ->whereNull('device_assigned_at')
            ->update(['device_assigned_at' => DB::raw('COALESCE(device_last_used_at, device_token_rotated_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->dropColumn('device_assigned_at');
        });
    }
};
