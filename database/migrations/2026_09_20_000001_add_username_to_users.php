<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username')->nullable()->after('name')->unique();
        });

        $used = [];

        DB::table('users')->orderBy('id')->get(['id', 'email'])->each(function (object $user) use (&$used): void {
            $base = Str::lower(Str::ascii(Str::before((string) $user->email, '@')));
            $base = preg_replace('/[^a-z0-9._-]+/', '', $base) ?: 'user';
            $username = $base;

            if (isset($used[$username])) {
                $username = $base.'-'.$user->id;
            }

            $used[$username] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_username_unique');
            $table->dropColumn('username');
        });
    }
};
