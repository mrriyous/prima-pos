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
            $table->date('date_of_birth')->nullable()->after('phone');
            $table->string('gender', 10)->nullable()->after('date_of_birth');
        });

        // Assignment rows are replaced on every staff save; the audit trail lives in activity_log.
        Schema::create('location_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('location_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamps();
        });

        $now = now();
        DB::table('users')
            ->whereNotNull('location_id')
            ->where('role', '!=', 'admin')
            ->orderBy('id')
            ->select(['id', 'location_id'])
            ->chunk(500, function ($users) use ($now): void {
                DB::table('location_user')->insert($users->map(fn ($user): array => [
                    'location_id' => $user->location_id,
                    'user_id' => $user->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });

        DB::table('users')->where('role', 'admin')->update(['assigned_to_all_locations' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('location_user');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['date_of_birth', 'gender']);
        });
    }
};
