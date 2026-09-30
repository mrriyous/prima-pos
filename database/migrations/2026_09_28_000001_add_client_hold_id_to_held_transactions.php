<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('held_transactions', function (Blueprint $table): void {
            $table->string('client_hold_id', 64)->nullable()->after('id');
            $table->unique(['pos_machine_id', 'client_hold_id'], 'held_transactions_machine_client_hold_unique');
        });
    }

    public function down(): void
    {
        Schema::table('held_transactions', function (Blueprint $table): void {
            $table->dropUnique('held_transactions_machine_client_hold_unique');
            $table->dropColumn('client_hold_id');
        });
    }
};
