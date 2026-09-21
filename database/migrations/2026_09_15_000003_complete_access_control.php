<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('role')->index();
        });

        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->string('active_register_key')->nullable()->after('status')->unique();
        });

        foreach (DB::table('cashier_shifts')->where('status', 'open')->orderBy('id')->get() as $shift) {
            DB::table('cashier_shifts')->where('id', $shift->id)->update([
                'active_register_key' => 'register:'.$shift->cash_register_id,
            ]);
        }

        $ownerId = DB::table('users')->orderBy('id')->value('id');
        if ($ownerId !== null) {
            DB::table('users')->where('id', $ownerId)->update(['role' => 'admin']);
        }
    }

    public function down(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table): void {
            $table->dropUnique(['active_register_key']);
            $table->dropColumn('active_register_key');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_active']);
            $table->dropColumn('is_active');
        });
    }
};
