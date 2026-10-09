<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->string('device_token_hash', 64)->nullable()->index();
            $table->string('device_token_hint', 12)->nullable();
            $table->timestamp('device_token_rotated_at')->nullable();
            $table->timestamp('device_last_used_at')->nullable();
        });

        Schema::create('cashier_api_sessions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('pos_machine_id')->index();
            $table->string('token_hash', 64)->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_api_sessions');

        Schema::table('pos_machines', function (Blueprint $table): void {
            $table->dropColumn([
                'device_token_hash',
                'device_token_hint',
                'device_token_rotated_at',
                'device_last_used_at',
            ]);
        });
    }
};
