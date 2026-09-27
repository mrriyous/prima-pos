<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->boolean('assigned_users_only')->default(false)->after('is_active');
        });

        // Assignment rows are replaced on every machine save; the audit trail lives in activity_log.
        Schema::create('pos_machine_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('pos_machine_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_machine_user');

        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->dropColumn('assigned_users_only');
        });
    }
};
