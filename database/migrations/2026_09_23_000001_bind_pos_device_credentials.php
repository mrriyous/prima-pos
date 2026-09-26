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
            $table->string('device_installation_hash', 64)->nullable()->after('device_token_hint');
            $table->timestamp('device_token_expires_at')->nullable()->after('device_token_rotated_at');
        });

        DB::table('pos_machines')
            ->whereNotNull('device_token_hash')
            ->whereNull('device_token_expires_at')
            ->update(['device_token_expires_at' => now()->addDays((int) config('pos.device_token_lifetime_days', 90))]);
    }

    public function down(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->dropColumn(['device_installation_hash', 'device_token_expires_at']);
        });
    }
};
