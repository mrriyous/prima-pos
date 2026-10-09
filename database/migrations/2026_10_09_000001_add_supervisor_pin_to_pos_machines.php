<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->string('supervisor_pin_hash', 64)->nullable()->after('assigned_users_only');
            $table->string('supervisor_pin_salt', 64)->nullable()->after('supervisor_pin_hash');
            $table->timestamp('supervisor_pin_changed_at')->nullable()->after('supervisor_pin_salt');
        });
    }

    public function down(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->dropColumn(['supervisor_pin_hash', 'supervisor_pin_salt', 'supervisor_pin_changed_at']);
        });
    }
};
